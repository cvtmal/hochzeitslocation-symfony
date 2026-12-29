<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\SaveAuthor;
use App\Cms\Command\SaveGuide;
use App\Cms\Exception\GuideNotFound;
use App\Cms\Exception\GuideSlugTaken;
use App\Cms\Exception\GuideStale;
use App\Cms\Exception\InvalidGuide;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * SaveGuide on the bus (#80): create and revise, the refusals, the `{}` of a guide without
 * criteria, the purge and the audit row.
 */
final class SaveGuideHandlerTest extends KernelTestCase
{
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private const array FAQ_ENTRY = ['question' => 'Was kostet eine freie Trauung?', 'answer' => 'Das hängt von der **Rednerin** ab.'];

    private string $authorId;

    protected function setUp(): void
    {
        $this->openTransaction();
        $id = $this->answer(new SaveAuthor(null, 'toni', 'Toni', 'Redaktion', null, null));
        self::assertIsString($id);
        $this->authorId = $id;
    }

    public function test_a_new_guide_is_stored_trimmed(): void
    {
        $id = $this->answer(new SaveGuide(
            null, 'freie-trauung', ' Freie Trauung ', "  \n", ' Freie Trauung: so findest du die Location ', ' Ein **Intro**. ',
            "## Ablauf\n\nText.\n", ['ceremony' => ['free_ceremony']], ' Locations mit freier Trauung ',
            [['question' => ' Was kostet eine freie Trauung? ', 'answer' => " Das hängt von der **Rednerin** ab.\n"]],
            $this->authorId, '2026-12-13',
        ));

        self::assertIsString($id);
        self::assertSame([
            'slug' => 'freie-trauung',
            'title' => 'Freie Trauung',
            'meta_description' => null,
            'h1' => 'Freie Trauung: so findest du die Location',
            'intro' => 'Ein **Intro**.',
            'body' => "## Ablauf\n\nText.",
            'criteria' => '{"ceremony": ["free_ceremony"]}',
            'list_heading' => 'Locations mit freier Trauung',
            'faq' => '[{"answer": "Das hängt von der **Rednerin** ab.", "question": "Was kostet eine freie Trauung?"}]',
            'author' => 'toni',
            'published_on' => '2026-12-13',
        ], $this->row($id));
    }

    public function test_a_guide_is_revised_and_keeps_its_id(): void
    {
        $id = $this->answer($this->guide('freie-trauung'));
        self::assertIsString($id);
        $otherAuthor = $this->answer(new SaveAuthor(null, 'mia', 'Mia', null, null, null));
        self::assertIsString($otherAuthor);

        self::assertSame($id, $this->answer(new SaveGuide($id, 'trauung-im-freien', null, 'Kurz', 'Neu', null, 'Neuer Text', [], null, [self::FAQ_ENTRY], $otherAuthor, null)));

        $row = $this->row($id);
        self::assertSame('trauung-im-freien', $row['slug']);
        self::assertSame('Neu', $row['h1']);
        self::assertSame('{}', $row['criteria']);
        self::assertSame('mia', $row['author']);
        self::assertNull($row['published_on']);
    }

    public function test_a_guide_keeps_its_own_slug_on_a_change(): void
    {
        $id = $this->answer($this->guide('freie-trauung'));
        self::assertIsString($id);

        self::assertSame($id, $this->answer($this->guide('freie-trauung', $id)));
    }

    public function test_a_taken_slug_is_refused(): void
    {
        $this->answer($this->guide('freie-trauung'));
        $other = $this->answer($this->guide('scheune'));
        self::assertIsString($other);

        $this->refusal($this->guide('freie-trauung'), GuideSlugTaken::class);
        $this->refusal($this->guide('freie-trauung', $other), GuideSlugTaken::class);
        self::assertSame(1, $this->rows('freie-trauung'));
    }

    public function test_the_slug_autor_is_reserved_for_the_author_pages(): void
    {
        $refusal = $this->refusal($this->guide('autor'), InvalidGuide::class);

        self::assertSame(InvalidGuide::slugReserved('autor')->getMessage(), $refusal->getMessage());
        self::assertSame(0, $this->rows('autor'));
    }

    #[DataProvider('malformedSlugs')]
    public function test_a_malformed_slug_is_refused(string $slug): void
    {
        $refusal = $this->refusal($this->guide($slug), InvalidGuide::class);

        self::assertSame(InvalidGuide::slugFormat($slug, 64)->getMessage(), $refusal->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSlugs(): iterable
    {
        foreach (['Trauung', 'a--b', '-a', 'a/b', 'freie trauung', ''] as $slug) {
            yield '"'.$slug.'"' => [$slug];
        }
        yield 'a closing line feed' => ["a\n"];
        yield '65 characters' => [str_repeat('a', 65)];
    }

    public function test_a_slug_of_64_characters_is_stored(): void
    {
        self::assertIsString($this->answer($this->guide(str_repeat('a', 64))));
    }

    public function test_the_texts_have_limits(): void
    {
        $this->refusal(new SaveGuide(null, 'a', null, null, str_repeat('h', 121), null, 'Text', [], null, [], $this->authorId, null), InvalidGuide::class);
        $this->refusal(new SaveGuide(null, 'a', str_repeat('t', 121), null, 'H1', null, 'Text', [], null, [], $this->authorId, null), InvalidGuide::class);
        $this->refusal(new SaveGuide(null, 'a', null, str_repeat('m', 321), 'H1', null, 'Text', [], null, [], $this->authorId, null), InvalidGuide::class);
        $this->refusal(new SaveGuide(null, 'a', null, null, 'H1', str_repeat('i', 5001), 'Text', [], null, [], $this->authorId, null), InvalidGuide::class);
        $this->refusal(new SaveGuide(null, 'a', null, null, 'H1', null, str_repeat('b', 50001), [], null, [], $this->authorId, null), InvalidGuide::class);
        $this->refusal(new SaveGuide(null, 'a', null, null, 'H1', null, 'Text', [], str_repeat('l', 121), [], $this->authorId, null), InvalidGuide::class);
        $refusal = $this->refusal(new SaveGuide(null, 'a', null, null, 'H1', null, "Text \0", [], null, [], $this->authorId, null), InvalidGuide::class);
        self::assertSame(InvalidGuide::unreadable('body')->getMessage(), $refusal->getMessage());

        self::assertIsString($this->answer(new SaveGuide(null, 'a', str_repeat('t', 120), str_repeat('m', 320), str_repeat('h', 120), str_repeat('i', 5000), str_repeat('b', 50000), [], str_repeat('l', 120), [], $this->authorId, null)));
    }

    public function test_h1_and_body_are_required(): void
    {
        $refusal = $this->refusal(new SaveGuide(null, 'a', null, null, '  ', null, 'Text', [], null, [], $this->authorId, null), InvalidGuide::class);
        self::assertSame(InvalidGuide::missing('h1')->getMessage(), $refusal->getMessage());

        $refusal = $this->refusal(new SaveGuide(null, 'a', null, null, 'H1', null, " \n", [], null, [], $this->authorId, null), InvalidGuide::class);
        self::assertSame(InvalidGuide::missing('body')->getMessage(), $refusal->getMessage());
    }

    /**
     * @param array<mixed> $faq
     */
    #[DataProvider('badFaq')]
    public function test_an_faq_entry_needs_exactly_a_question_and_an_answer(array $faq, int $number): void
    {
        $refusal = $this->refusal($this->guide('a', faq: $faq), InvalidGuide::class);

        self::assertSame(InvalidGuide::faqEntry($number)->getMessage(), $refusal->getMessage());
    }

    /**
     * @return iterable<string, array{array<mixed>, int}>
     */
    public static function badFaq(): iterable
    {
        yield 'an empty answer' => [[self::FAQ_ENTRY, ['question' => 'Frage?', 'answer' => '  ']], 2];
        yield 'no answer' => [[['question' => 'Frage?']], 1];
        yield 'a third key' => [[self::FAQ_ENTRY + ['extra' => 'x']], 1];
        yield 'a long question' => [[['question' => str_repeat('q', 201), 'answer' => 'A']], 1];
        yield 'a long answer' => [[['question' => 'Q', 'answer' => str_repeat('a', 5001)]], 1];
        yield 'not an array' => [['Frage?'], 1];
    }

    public function test_at_most_twenty_faq_entries_as_a_list(): void
    {
        $this->refusal($this->guide('a', faq: array_fill(0, 21, self::FAQ_ENTRY)), InvalidGuide::class);
        $this->refusal($this->guide('a', faq: ['one' => self::FAQ_ENTRY]), InvalidGuide::class);

        self::assertIsString($this->answer($this->guide('a', faq: array_fill(0, 20, self::FAQ_ENTRY))));
    }

    public function test_criteria_of_the_wrong_shape_are_refused(): void
    {
        $refusal = $this->refusal($this->guide('a', criteria: ['kind' => [['castle']]]), InvalidGuide::class);

        self::assertSame(InvalidGuide::criteriaShape()->getMessage(), $refusal->getMessage());
    }

    public function test_an_unknown_author_is_refused(): void
    {
        foreach (['019b1a2c-0000-7000-8000-000000000001', 'no-uuid'] as $authorId) {
            $refusal = $this->refusal(new SaveGuide(null, 'a', null, null, 'H1', null, 'Text', [], null, [], $authorId, null), InvalidGuide::class);
            self::assertSame(InvalidGuide::unknownAuthor($authorId)->getMessage(), $refusal->getMessage());
        }
    }

    public function test_an_unknown_guide_is_refused(): void
    {
        $this->refusal($this->guide('a', '019b1a2c-0000-7000-8000-000000000001'), GuideNotFound::class);
        $this->refusal($this->guide('a', 'no-uuid'), GuideNotFound::class);
    }

    #[DataProvider('invalidDates')]
    public function test_an_invalid_publication_date_is_refused(string $date): void
    {
        $refusal = $this->refusal($this->guide('a', publishedOn: $date), InvalidGuide::class);

        self::assertSame(InvalidGuide::publishedOn($date)->getMessage(), $refusal->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidDates(): iterable
    {
        foreach (['2026-02-30', '13.12.2026', '2026-12-13T10:00', '2026-1-5', 'morgen'] as $date) {
            yield $date => [$date];
        }
    }

    public function test_a_video_link_is_stored_in_its_canonical_form_and_cleared_again(): void
    {
        $id = $this->answer($this->guide('a', videoUrl: ' https://youtu.be/dQw4w9WgXcQ?t=10 '));
        self::assertIsString($id);
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $this->videoUrl($id));

        $this->answer($this->guide('a', $id, videoUrl: ''));
        self::assertNull($this->videoUrl($id));
    }

    public function test_a_video_of_another_host_is_refused_on_its_field(): void
    {
        $refusal = $this->refusal($this->guide('a', videoUrl: 'https://example.ch/film.mp4'), InvalidGuide::class);

        self::assertInstanceOf(InvalidGuide::class, $refusal);
        self::assertSame('video', $refusal->field);
        self::assertSame(0, $this->rows('a'));
    }

    public function test_each_save_purges_the_listings_once_and_a_refusal_never(): void
    {
        $purges = $this->purger()->listings;

        $this->refusal($this->guide('autor'), InvalidGuide::class);
        self::assertSame($purges, $this->purger()->listings);

        $id = $this->answer($this->guide('freie-trauung'));
        self::assertIsString($id);
        self::assertSame($purges + 1, $this->purger()->listings);

        $this->answer($this->guide('freie-trauung', $id));
        self::assertSame($purges + 2, $this->purger()->listings);
    }

    public function test_the_audit_row_names_the_guide_by_its_slug_and_no_text(): void
    {
        $id = $this->answer(new SaveGuide(null, 'freie-trauung', 'Ein geheimer Titel', null, 'Geheim', 'Ein geheimer Text', 'Geheimer Text', [], null, [], $this->authorId, '2026-12-13'));
        self::assertIsString($id);
        $this->refusal($this->guide('autor'), InvalidGuide::class);

        $rows = $this->connection->fetchAllAssociative("SELECT command, subject_id, changes::text AS changes FROM admin_audit_log WHERE subject_type = 'guide'");

        self::assertSame([['command' => SaveGuide::class, 'subject_id' => 'freie-trauung', 'changes' => '{"created": true, "published_on": "2026-12-13"}']], $rows);
        self::assertStringNotContainsString('eheim', (string) $this->connection->fetchOne("SELECT string_agg(changes::text, ' ') FROM admin_audit_log"));
    }

    public function test_a_stale_token_is_refused(): void
    {
        $id = $this->answer($this->guide('freie-trauung'));
        self::assertIsString($id);
        $token = $this->token($id);
        // Reloaded, or the in-memory microseconds could round to the token minus one.
        $this->em->clear();

        $refusal = $this->refusal($this->guide('freie-trauung', $id, loadedAt: (string) ((int) $token - 1), h1: 'Neu'), GuideStale::class);

        self::assertSame(GuideStale::forSlug('freie-trauung')->getMessage(), $refusal->getMessage());
        self::assertSame('Freie Trauung', $this->row($id)['h1']);
    }

    public function test_a_fresh_token_is_accepted(): void
    {
        $id = $this->answer($this->guide('freie-trauung'));
        self::assertIsString($id);
        $token = $this->token($id);
        // updated_at is TIMESTAMP(0): reload, so the entity holds the stored, rounded value.
        $this->em->clear();

        self::assertSame($id, $this->answer($this->guide('freie-trauung', $id, loadedAt: $token, h1: 'Neu')));
        self::assertSame('Neu', $this->row($id)['h1']);
    }

    /**
     * @param array<mixed> $criteria
     * @param array<mixed> $faq
     */
    private function guide(string $slug, ?string $id = null, array $criteria = ['ceremony' => ['free_ceremony']], array $faq = [], ?string $publishedOn = null, ?string $loadedAt = null, string $h1 = 'Freie Trauung', ?string $videoUrl = null): SaveGuide
    {
        return new SaveGuide($id, $slug, null, null, $h1, null, 'Ein Text.', $criteria, null, $faq, $this->authorId, $publishedOn, $loadedAt, $videoUrl);
    }

    private function videoUrl(string $id): mixed
    {
        return $this->connection->fetchOne('SELECT video_url FROM guides WHERE id = :id', ['id' => $id]);
    }

    private function token(string $id): string
    {
        $token = $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM guides WHERE id = :id', ['id' => $id]);
        self::assertIsNumeric($token);

        return (string) $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $id): array
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT g.slug, g.title, g.meta_description, g.h1, g.intro, g.body, g.criteria::text AS criteria, g.list_heading,
                   g.faq::text AS faq, a.slug AS author, g.published_on
            FROM guides g
            JOIN authors a ON a.id = g.author_id
            WHERE g.id = :id
            SQL, ['id' => $id]);
        self::assertIsArray($row);

        return $row;
    }

    private function rows(string $slug): int
    {
        $count = $this->connection->fetchOne('SELECT COUNT(*) FROM guides WHERE slug = :slug', ['slug' => $slug]);
        self::assertIsNumeric($count);

        return (int) $count;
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
