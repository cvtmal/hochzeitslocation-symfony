<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\SaveAuthor;
use App\Cms\Exception\AuthorNotFound;
use App\Cms\Exception\AuthorSlugTaken;
use App\Cms\Exception\AuthorStale;
use App\Cms\Exception\InvalidAuthor;
use App\Media\MediaPaths;
use App\Media\ValueObject\ImageFormat;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\RecordingHttpCachePurger;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * SaveAuthor on the bus (#80): create and revise, the refusals, the photo through the S9
 * pipeline, its removal, the purge and the audit row.
 */
final class SaveAuthorHandlerTest extends KernelTestCase
{
    use RollsBackDatabase {
        setUp as private openTransaction;
        tearDown as private rollBack;
    }

    private MediaPaths $paths;
    private string $upload;

    protected function setUp(): void
    {
        $this->openTransaction();
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        $this->paths = $paths;
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'author-photo-');
    }

    protected function tearDown(): void
    {
        @unlink($this->upload);
        MediaFiles::removeDirectory($this->paths->mediaRoot().'/authors');
        MediaFiles::removeDirectory($this->paths->authorPhotoDirectory());
        $this->rollBack();
    }

    public function test_a_new_author_is_stored_trimmed(): void
    {
        $id = $this->answer(new SaveAuthor(null, 'toni', ' Toni ', ' Redaktion ', " Schreibt über **Hochzeiten**.\n", ' https://example.ch/toni ', instagram: ' @toni.hochzeit '));

        self::assertIsString($id);
        self::assertSame([
            'slug' => 'toni',
            'name' => 'Toni',
            'role' => 'Redaktion',
            'bio' => 'Schreibt über **Hochzeiten**.',
            'link_url' => 'https://example.ch/toni',
            'instagram' => 'https://www.instagram.com/toni.hochzeit',
            'photo' => null,
            'photo_extension' => null,
        ], $this->row($id));
    }

    public function test_an_author_is_revised_and_keeps_its_id(): void
    {
        $id = $this->answer($this->author('toni'));
        self::assertIsString($id);

        self::assertSame($id, $this->answer(new SaveAuthor($id, 'toni-muster', 'Toni Muster', '  ', null, null)));

        $row = $this->row($id);
        self::assertSame('toni-muster', $row['slug']);
        self::assertSame('Toni Muster', $row['name']);
        self::assertNull($row['role']);
    }

    public function test_a_taken_slug_is_refused(): void
    {
        $this->answer($this->author('toni'));
        $mia = $this->answer($this->author('mia'));
        self::assertIsString($mia);

        $this->refusal($this->author('toni'), AuthorSlugTaken::class);
        $this->refusal($this->author('toni', $mia), AuthorSlugTaken::class);
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM authors WHERE slug = 'toni'"));
    }

    #[DataProvider('malformedSlugs')]
    public function test_a_malformed_slug_is_refused(string $slug): void
    {
        $refusal = $this->refusal($this->author($slug), InvalidAuthor::class);

        self::assertSame(InvalidAuthor::slugFormat($slug, 64)->getMessage(), $refusal->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSlugs(): iterable
    {
        foreach (['Toni', 'a--b', 'a/b', ''] as $slug) {
            yield '"'.$slug.'"' => [$slug];
        }
        yield 'a closing line feed' => ["a\n"];
        yield '65 characters' => [str_repeat('a', 65)];
    }

    public function test_the_name_is_required_and_the_texts_have_limits(): void
    {
        $refusal = $this->refusal(new SaveAuthor(null, 'a', '  ', null, null, null), InvalidAuthor::class);
        self::assertSame(InvalidAuthor::missing('name')->getMessage(), $refusal->getMessage());

        $this->refusal(new SaveAuthor(null, 'a', str_repeat('n', 121), null, null, null), InvalidAuthor::class);
        $this->refusal(new SaveAuthor(null, 'a', 'A', str_repeat('r', 121), null, null), InvalidAuthor::class);
        $this->refusal(new SaveAuthor(null, 'a', 'A', null, str_repeat('b', 5001), null), InvalidAuthor::class);
        $refusal = $this->refusal(new SaveAuthor(null, 'a', 'A', null, "Bio\0", null), InvalidAuthor::class);
        self::assertSame(InvalidAuthor::unreadable('bio')->getMessage(), $refusal->getMessage());

        self::assertIsString($this->answer(new SaveAuthor(null, 'a', str_repeat('n', 120), str_repeat('r', 120), str_repeat('b', 5000), 'https://example.ch/'.str_repeat('p', 236))));
    }

    #[DataProvider('badLinks')]
    public function test_a_link_other_than_http_or_https_is_refused(string $link): void
    {
        $this->refusal(new SaveAuthor(null, 'a', 'A', null, null, $link), InvalidAuthor::class);

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badLinks(): iterable
    {
        yield 'javascript' => ['javascript:alert(1)'];
        yield 'javascript with slashes' => ['javascript://example.ch/%0Aalert(1)'];
        yield 'mailto' => ['mailto:toni@example.ch'];
        yield 'no scheme' => ['example.ch/toni'];
        yield 'no host' => ['https:///toni'];
        yield 'a space' => ['https://example.ch/to ni'];
        yield '256 characters' => ['https://example.ch/'.str_repeat('p', 237)];
    }

    public function test_an_instagram_address_that_names_no_profile_is_refused(): void
    {
        $refusal = $this->refusal(new SaveAuthor(null, 'a', 'A', null, null, null, instagram: 'https://www.instagram.com/p/Cabc123/'), InvalidAuthor::class);

        self::assertSame(InvalidAuthor::instagram()->getMessage(), $refusal->getMessage());
        self::assertSame(0, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM authors WHERE slug = 'a'"));
    }

    public function test_a_revision_keeps_the_instagram_address_it_carries_and_removes_a_missing_one(): void
    {
        $id = $this->answer(new SaveAuthor(null, 'toni', 'Toni', null, null, null, instagram: 'toni'));
        self::assertIsString($id);

        $this->answer(new SaveAuthor($id, 'toni', 'Toni Neu', null, null, null, instagram: 'https://www.instagram.com/toni'));
        self::assertSame('https://www.instagram.com/toni', $this->row($id)['instagram']);

        $this->answer(new SaveAuthor($id, 'toni', 'Toni Neu', null, null, null, instagram: ' '));
        self::assertNull($this->row($id)['instagram']);
    }

    public function test_an_unknown_author_is_refused(): void
    {
        $this->refusal($this->author('a', '019b1a2c-0000-7000-8000-000000000001'), AuthorNotFound::class);
        $this->refusal($this->author('a', 'no-uuid'), AuthorNotFound::class);
    }

    public function test_a_photo_is_stored_with_its_variants_and_extension(): void
    {
        file_put_contents($this->upload, TestImages::jpeg(800, 400));

        $id = $this->answer($this->author('toni', photoPath: $this->upload, photoMimeType: 'image/jpeg'));

        self::assertIsString($id);
        $row = $this->row($id);
        self::assertSame('jpg', $row['photo_extension']);
        $photo = $this->photo($id);
        self::assertSame(800, $photo['width']);
        self::assertSame([360, 640], $photo['variants']['widths']);
        $basename = $photo['basename'];
        self::assertIsString($basename);
        self::assertNotSame($id, $basename);
        self::assertFileExists($this->paths->authorPhotoOriginal($basename, 'jpg'));
        self::assertFileExists($this->paths->authorPhotoDirectory().'/'.$basename.'-360.jpg');
        self::assertFileExists($this->paths->publicDirectory().substr(MediaPaths::authorPhotoUrl($basename, 640, ImageFormat::Jpeg), \strlen(MediaPaths::URL_PREFIX)));
    }

    public function test_a_new_photo_gets_a_new_basename_and_the_old_files_stay(): void
    {
        file_put_contents($this->upload, TestImages::jpeg(800, 400));
        $id = $this->answer($this->author('toni', photoPath: $this->upload, photoMimeType: 'image/jpeg'));
        self::assertIsString($id);
        $first = $this->photo($id)['basename'];
        self::assertIsString($first);

        file_put_contents($this->upload, TestImages::transparentPng(400, 400));
        $this->answer($this->author('toni', $id, photoPath: $this->upload, photoMimeType: 'image/png'));

        $second = $this->photo($id)['basename'];
        self::assertIsString($second);
        self::assertNotSame($first, $second);
        self::assertSame('png', $this->row($id)['photo_extension']);
        self::assertFileExists($this->paths->authorPhotoDirectory().'/'.$second.'-360.jpg');
        self::assertFileExists($this->paths->authorPhotoDirectory().'/'.$first.'-360.jpg');
    }

    public function test_remove_photo_clears_both_columns(): void
    {
        file_put_contents($this->upload, TestImages::jpeg(800, 400));
        $id = $this->answer($this->author('toni', photoPath: $this->upload, photoMimeType: 'image/jpeg'));
        self::assertIsString($id);

        $this->answer($this->author('toni', $id, removePhoto: true));

        $row = $this->row($id);
        self::assertNull($row['photo']);
        self::assertNull($row['photo_extension']);
    }

    public function test_a_photo_of_another_type_or_unreadable_is_refused_and_leaves_no_file(): void
    {
        file_put_contents($this->upload, TestImages::jpeg(800, 400));
        $this->refusal($this->author('toni', photoPath: $this->upload, photoMimeType: 'image/gif'), InvalidAuthor::class);

        file_put_contents($this->upload, 'no image at all');
        $refusal = $this->refusal($this->author('toni', photoPath: $this->upload, photoMimeType: 'image/jpeg'), InvalidAuthor::class);

        self::assertSame(InvalidAuthor::photo()->getMessage(), $refusal->getMessage());
        self::assertSame([], glob($this->paths->mediaRoot().'/authors/*') ?: []);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors'));
    }

    public function test_a_stale_token_is_refused_and_a_fresh_one_accepted(): void
    {
        $id = $this->answer($this->author('toni'));
        self::assertIsString($id);
        $token = $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM authors WHERE id = :id', ['id' => $id]);
        self::assertIsNumeric($token);
        // updated_at is TIMESTAMP(0): reload, so the entity holds the stored, rounded value.
        $this->em->clear();

        $refusal = $this->refusal(new SaveAuthor($id, 'toni', 'Neu', null, null, null, loadedAt: (string) ((int) $token - 1)), AuthorStale::class);
        self::assertSame(AuthorStale::forSlug('toni')->getMessage(), $refusal->getMessage());

        $this->answer(new SaveAuthor($id, 'toni', 'Neu', null, null, null, loadedAt: (string) $token));
        self::assertSame('Neu', $this->row($id)['name']);
    }

    public function test_each_save_purges_the_listings_and_leaves_an_audit_row_without_text(): void
    {
        $purger = self::getContainer()->get(RecordingHttpCachePurger::class);
        self::assertInstanceOf(RecordingHttpCachePurger::class, $purger);
        $purges = $purger->listings;

        $this->refusal(new SaveAuthor(null, 'toni', 'Toni', null, 'Geheim', 'javascript:x'), InvalidAuthor::class);
        self::assertSame($purges, $purger->listings);
        $id = $this->answer(new SaveAuthor(null, 'toni', 'Toni', null, 'Eine geheime Bio', null));
        self::assertSame($purges + 1, $purger->listings);

        self::assertIsString($id);
        $rows = $this->connection->fetchAllAssociative("SELECT command, subject_id, changes::text AS changes FROM admin_audit_log WHERE subject_type = 'author'");
        self::assertSame([['command' => SaveAuthor::class, 'subject_id' => 'toni', 'changes' => '{"photo": "kept", "created": true}']], $rows);
    }

    private function author(string $slug, ?string $id = null, ?string $photoPath = null, ?string $photoMimeType = null, bool $removePhoto = false): SaveAuthor
    {
        return new SaveAuthor($id, $slug, 'Toni', null, null, null, $photoPath, $photoMimeType, $removePhoto);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT slug, name, role, bio, link_url, instagram, photo, photo_extension FROM authors WHERE id = :id', ['id' => $id]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function photo(string $id): array
    {
        $photo = json_decode((string) $this->row($id)['photo'], true);
        self::assertIsArray($photo);

        return $photo;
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
