<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveExpertReport;
use App\Cms\Exception\ExpertReportNotFound;
use App\Cms\Exception\ExpertReportSlugTaken;
use App\Cms\Exception\ExpertReportStale;
use App\Cms\Exception\InvalidExpertReport;
use App\Factory\VenueFactory;
use App\Media\MediaPaths;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use App\Venues\Exception\VenueNotFound;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Zenstruck\Foundry\Test\Factories;

/**
 * SaveExpertReport on the bus (#22): create and revise, the refusals, the one venue, the cover
 * through the S9 pipeline, the purges and the audit row.
 */
final class SaveExpertReportHandlerTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase {
        setUp as private openTransaction;
        tearDown as private rollBack;
    }

    private MediaPaths $paths;
    private string $upload;
    private string $authorId;
    private int $venueNumber;

    protected function setUp(): void
    {
        $this->openTransaction();
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        $this->paths = $paths;
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'report-cover-');
        $id = $this->answer(new SaveAuthor(null, 'dj-junus', 'DJ Junus', 'Hochzeits-DJ', null, 'https://example.ch'));
        self::assertIsString($id);
        $this->authorId = $id;
        $this->venueNumber = VenueFactory::createOne()->number();
    }

    protected function tearDown(): void
    {
        @unlink($this->upload);
        MediaFiles::removeDirectory($this->paths->mediaRoot().'/articles');
        MediaFiles::removeDirectory($this->paths->articleImageDirectory());
        $this->rollBack();
    }

    public function test_a_new_report_is_stored_trimmed(): void
    {
        $id = $this->answer(new SaveExpertReport(
            null, 'moschti', ' Moschti ', "  \n", ' Heiraten in der Moschti ', ' Ein **Intro**. ', "## Ablauf\n\nText.\n", ' Ein Zitat. ',
            ' https://youtu.be/dQw4w9WgXcQ?t=10 ', $this->venueNumber, $this->authorId, '2026-12-13',
        ));

        self::assertIsString($id);
        self::assertSame([
            'slug' => 'moschti',
            'title' => 'Moschti',
            'meta_description' => null,
            'h1' => 'Heiraten in der Moschti',
            'intro' => 'Ein **Intro**.',
            'body' => "## Ablauf\n\nText.",
            'quote' => 'Ein Zitat.',
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'cover' => null,
            'venue' => $this->venueNumber,
            'author' => 'dj-junus',
            'published_on' => '2026-12-13',
        ], $this->row($id));
    }

    public function test_a_report_is_revised_moves_to_another_venue_and_both_pages_are_purged(): void
    {
        $id = $this->answer($this->report('moschti'));
        self::assertIsString($id);
        $other = VenueFactory::createOne()->number();
        [$listings, $venues] = [$this->purger()->listings, $this->purger()->venues];

        self::assertSame($id, $this->answer($this->report('andere', $id, h1: 'Neu', venueNumber: $other)));

        $row = $this->row($id);
        self::assertSame(['andere', 'Neu', $other, null], [$row['slug'], $row['h1'], $row['venue'], $row['published_on']]);
        self::assertSame($listings + 1, $this->purger()->listings);
        self::assertSame([...$venues, $other, $this->venueNumber], $this->purger()->venues);
    }

    public function test_a_save_purges_the_listings_and_the_venue_once_and_a_refusal_nothing(): void
    {
        [$listings, $venues] = [$this->purger()->listings, $this->purger()->venues];

        $this->refusal($this->report('Moschti'), InvalidExpertReport::class);
        self::assertSame([$listings, $venues], [$this->purger()->listings, $this->purger()->venues]);

        $id = $this->answer($this->report('moschti'));
        self::assertIsString($id);
        $this->answer($this->report('moschti', $id));
        self::assertSame($listings + 2, $this->purger()->listings);
        self::assertSame([...$venues, $this->venueNumber, $this->venueNumber], $this->purger()->venues);
    }

    public function test_a_taken_slug_is_refused(): void
    {
        $this->answer($this->report('moschti'));
        $other = $this->answer($this->report('scheune'));
        self::assertIsString($other);

        $this->refusal($this->report('moschti'), ExpertReportSlugTaken::class);
        $this->refusal($this->report('moschti', $other), ExpertReportSlugTaken::class);
        self::assertSame($other, $this->answer($this->report('scheune', $other)));
    }

    #[DataProvider('malformedSlugs')]
    public function test_a_malformed_slug_is_refused(string $slug): void
    {
        $refusal = $this->refusal($this->report($slug), InvalidExpertReport::class);

        self::assertSame(InvalidExpertReport::slugFormat($slug, 64)->getMessage(), $refusal->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSlugs(): iterable
    {
        foreach (['Moschti', 'a--b', '-a', 'a/b', ''] as $slug) {
            yield '"'.$slug.'"' => [$slug];
        }
        yield 'a closing line feed' => ["a\n"];
        yield '65 characters' => [str_repeat('a', 65)];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('refusedValues')]
    public function test_a_refused_value_names_its_field(string $field, array $values): void
    {
        $refusal = $this->refusal($this->report(...['slug' => 'a', ...$values]), InvalidExpertReport::class);

        self::assertInstanceOf(InvalidExpertReport::class, $refusal);
        self::assertSame($field, $refusal->field);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports'));
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function refusedValues(): iterable
    {
        yield 'a long title' => ['title', ['title' => str_repeat('t', 121)]];
        yield 'a long meta description' => ['meta description', ['metaDescription' => str_repeat('m', 321)]];
        yield 'a long h1' => ['h1', ['h1' => str_repeat('h', 121)]];
        yield 'no h1' => ['h1', ['h1' => '  ']];
        yield 'a long intro' => ['intro', ['intro' => str_repeat('i', 5001)]];
        yield 'a long body' => ['body', ['body' => str_repeat('b', 50001)]];
        yield 'no body' => ['body', ['body' => " \n"]];
        yield 'a NUL in the body' => ['body', ['body' => "Text \0"]];
        yield 'a long quote' => ['quote', ['quote' => str_repeat('q', 301)]];
        yield 'invalid UTF-8 in the quote' => ['quote', ['quote' => "\xFF"]];
        yield 'a video of another host' => ['video', ['videoUrl' => 'https://example.ch/film.mp4']];
        yield 'an impossible date' => ['published on', ['publishedOn' => '2026-02-30']];
        yield 'an unknown author' => ['author', ['authorId' => '019b1a2c-0000-7000-8000-000000000001']];
        yield 'an author id that is no UUID' => ['author', ['authorId' => 'no-uuid']];
    }

    public function test_an_unknown_venue_is_refused(): void
    {
        $refusal = $this->refusal($this->report('a', venueNumber: 999999999), VenueNotFound::class);

        self::assertInstanceOf(VenueNotFound::class, $refusal);
        self::assertSame(999999999, $refusal->venueNumber);
    }

    public function test_an_unknown_report_is_refused(): void
    {
        $this->refusal($this->report('a', '019b1a2c-0000-7000-8000-000000000001'), ExpertReportNotFound::class);
        $this->refusal($this->report('a', 'no-uuid'), ExpertReportNotFound::class);
    }

    public function test_a_cover_is_stored_kept_replaced_and_removed(): void
    {
        file_put_contents($this->upload, TestImages::jpeg(800, 400));
        $id = $this->answer($this->report('moschti', coverPath: $this->upload));
        self::assertIsString($id);
        $first = $this->coverBasename($id);
        self::assertIsString($first);
        self::assertFileExists($this->paths->articleImageOriginal($first, 'jpg'));
        self::assertFileExists($this->paths->articleImageDirectory().'/'.$first.'-640.jpg');

        $this->answer($this->report('moschti', $id));
        self::assertSame($first, $this->coverBasename($id));

        $this->answer($this->report('moschti', $id, coverPath: $this->upload));
        $second = $this->coverBasename($id);
        self::assertNotSame($first, $second);

        $this->answer($this->report('moschti', $id, removeCover: true));
        self::assertNull($this->coverBasename($id));
    }

    public function test_an_unreadable_cover_is_refused_and_leaves_no_file(): void
    {
        file_put_contents($this->upload, 'kein Bild');

        $refusal = $this->refusal($this->report('moschti', coverPath: $this->upload), InvalidExpertReport::class);

        self::assertInstanceOf(InvalidExpertReport::class, $refusal);
        self::assertSame('cover', $refusal->field);
        self::assertSame([], glob($this->paths->mediaRoot().'/articles/*'));
        $this->refusal($this->report('moschti', coverPath: $this->upload, coverMimeType: 'image/gif'), InvalidExpertReport::class);
    }

    public function test_the_audit_row_names_the_report_by_its_slug_and_no_text(): void
    {
        $this->answer($this->report('moschti', h1: 'Geheim', quote: 'Ein geheimes Zitat'));

        self::assertSame(
            [['command' => SaveExpertReport::class, 'subject_id' => 'moschti']],
            $this->connection->fetchAllAssociative("SELECT command, subject_id FROM admin_audit_log WHERE subject_type = 'expert_report'"),
        );
        $changes = (string) $this->connection->fetchOne("SELECT changes::text FROM admin_audit_log WHERE subject_type = 'expert_report'");
        self::assertEquals(['created' => true, 'venue' => $this->venueNumber, 'published_on' => null, 'cover' => 'kept'], json_decode($changes, true));
        self::assertStringNotContainsString('eheim', $changes);
    }

    public function test_a_stale_token_is_refused_and_a_fresh_one_accepted(): void
    {
        $id = $this->answer($this->report('moschti'));
        self::assertIsString($id);
        $token = (string) $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM expert_reports WHERE id = ?', [$id]);
        // updated_at is TIMESTAMP(0): reload, so the entity holds the stored, rounded value.
        $this->em->clear();

        $this->refusal($this->report('moschti', $id, h1: 'Neu', loadedAt: (string) ((int) $token - 1)), ExpertReportStale::class);
        self::assertSame('Heiraten in der Moschti', $this->row($id)['h1']);

        $this->em->clear();
        self::assertSame($id, $this->answer($this->report('moschti', $id, h1: 'Neu', loadedAt: $token)));
        self::assertSame('Neu', $this->row($id)['h1']);
    }

    private function report(
        string $slug,
        ?string $id = null,
        ?string $title = null,
        ?string $metaDescription = null,
        string $h1 = 'Heiraten in der Moschti',
        ?string $intro = null,
        string $body = 'Ein Text.',
        ?string $quote = null,
        ?string $videoUrl = null,
        ?int $venueNumber = null,
        ?string $authorId = null,
        ?string $publishedOn = null,
        ?string $coverPath = null,
        string $coverMimeType = 'image/jpeg',
        bool $removeCover = false,
        ?string $loadedAt = null,
    ): SaveExpertReport {
        return new SaveExpertReport(
            $id, $slug, $title, $metaDescription, $h1, $intro, $body, $quote, $videoUrl, $venueNumber ?? $this->venueNumber, $authorId ?? $this->authorId,
            $publishedOn, $coverPath, null === $coverPath ? null : $coverMimeType, $removeCover, $loadedAt,
        );
    }

    private function coverBasename(string $id): mixed
    {
        return $this->connection->fetchOne("SELECT cover->>'basename' FROM expert_reports WHERE id = ?", [$id]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $id): array
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT r.slug, r.title, r.meta_description, r.h1, r.intro, r.body, r.quote, r.video_url, r.cover, v.number AS venue,
                   a.slug AS author, r.published_on
            FROM expert_reports r
            JOIN venues v ON v.id = r.venue_id
            JOIN authors a ON a.id = r.author_id
            WHERE r.id = :id
            SQL, ['id' => $id]);
        self::assertIsArray($row);

        return $row;
    }

    private function purger(): RecordingHttpCachePurger
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);

        return $purger;
    }

    private function answer(object $command): mixed
    {
        return $this->bus()->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @template T of \Throwable
     *
     * @param class-string<T> $expected
     *
     * @return T
     */
    private function refusal(object $command, string $expected): \Throwable
    {
        try {
            $this->bus()->dispatch($command);
        } catch (HandlerFailedException $failure) {
            $refusal = $failure->getPrevious();
            self::assertInstanceOf($expected, $refusal);

            return $refusal;
        }

        self::fail('The command should have been refused.');
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
