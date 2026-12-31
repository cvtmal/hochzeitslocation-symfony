<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Cms\VenuePhotoUpload;
use App\Contributions\FileStore;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The files on disk and their previews (#102, R-92, S30).
 */
final class FileStoreTest extends KernelTestCase
{
    private const string INVITATION = '0197f000-0000-7000-8000-000000000001';
    private const string FILE = '0197f000-0000-7000-8000-0000000000aa';

    private string $directory;
    private FileStore $store;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/file-store-'.uniqid();
        $upload = self::getContainer()->get(VenuePhotoUpload::class);
        self::assertInstanceOf(VenuePhotoUpload::class, $upload);
        $this->store = new FileStore($this->directory.'/store', $upload);
    }

    protected function tearDown(): void
    {
        MediaFiles::removeDirectory($this->directory);
        parent::tearDown();
    }

    public function test_a_jpeg_is_stored_as_sent_with_a_small_preview(): void
    {
        $bytes = TestImages::jpeg(1000, 500);
        $this->put($bytes, 'jpg', 'image/jpeg');

        self::assertSame([self::FILE.'.jpg', self::FILE.'.preview.jpg'], $this->stored());
        self::assertStringEqualsFile($this->store->path(self::INVITATION, self::FILE.'.jpg'), $bytes);
        self::assertSame([360, 180], MediaFiles::size($this->preview('jpg')));
    }

    public function test_the_preview_of_a_turned_photo_is_upright(): void
    {
        $this->put(TestImages::withOrientation(TestImages::jpeg(1000, 500), 6), 'jpg', 'image/jpeg');

        self::assertSame([360, 720], MediaFiles::size($this->preview('jpg')));
        $preview = MediaFiles::image($this->preview('jpg'));
        self::assertSame('red', TestImages::colorNameAt($preview, 100, 180));
        self::assertSame('blue', TestImages::colorNameAt($preview, 100, 540));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function withoutPreview(): iterable
    {
        yield 'HEIC' => [QuestionnaireFiles::heic(), 'heic', 'image/heic'];
        yield 'PNG above 25 megapixels' => [TestImages::pngHeader(5001, 5000), 'png', 'image/png'];
        yield 'a broken picture' => [TestImages::pngHeaderOnly(800, 400), 'png', 'image/png'];
        yield 'a JPEG with too many scans' => [TestImages::jpegWithScans(64, 48, 120), 'jpg', 'image/jpeg'];
    }

    #[DataProvider('withoutPreview')]
    public function test_a_file_without_a_possible_preview_is_stored_all_the_same(string $bytes, string $extension, string $mimeType): void
    {
        $this->put($bytes, $extension, $mimeType);

        self::assertSame([self::FILE.'.'.$extension], $this->stored());
        self::assertStringEqualsFile($this->store->path(self::INVITATION, self::FILE.'.'.$extension), $bytes);
    }

    #[TestWith([5000, 5000, 'image/png', false])]
    #[TestWith([5001, 5000, 'image/png', true])]
    #[TestWith([8000, 5000, 'image/jpeg', false])]
    #[TestWith([8001, 5000, 'image/jpeg', true])]
    public function test_a_png_has_a_lower_pixel_limit(int $width, int $height, string $mimeType, bool $tooMany): void
    {
        self::assertSame($tooMany, FileStore::hasTooManyPixels($width, $height, $mimeType));
    }

    public function test_remove_takes_the_file_and_its_preview_and_remove_all_the_directory(): void
    {
        $this->put(TestImages::jpeg(), 'jpg', 'image/jpeg');
        $this->store->remove(self::INVITATION, self::FILE.'.jpg');
        self::assertSame([], $this->stored());

        $this->put(TestImages::jpeg(), 'jpg', 'image/jpeg');
        $this->store->removeAll(self::INVITATION);
        self::assertDirectoryDoesNotExist(\dirname($this->store->path(self::INVITATION, 'x')));

        $this->store->remove(self::INVITATION, self::FILE.'.jpg');
        $this->store->removeAll(self::INVITATION);
    }

    public function test_a_file_that_cannot_be_read_is_an_error_and_leaves_nothing(): void
    {
        try {
            $this->store->put(self::INVITATION, self::FILE.'.jpg', $this->directory.'/missing', 'image/jpeg');
            self::fail('A missing source was stored.');
        } catch (\RuntimeException) {
            self::assertSame([], $this->stored());
        }
    }

    public function test_pieces_are_appended_in_order(): void
    {
        self::assertSame(4, $this->append(0, 'abcd'));
        self::assertSame(3, $this->append(4, 'efg'));

        self::assertStringEqualsFile($this->video(), 'abcdefg');
    }

    public function test_bytes_behind_the_offset_are_cut_off_first(): void
    {
        $this->append(0, 'abcd-never-recorded');
        $this->append(4, 'ef');

        self::assertStringEqualsFile($this->video(), 'abcdef');
    }

    public function test_never_more_than_the_allowed_bytes_are_written(): void
    {
        self::assertSame(3, $this->append(0, 'abcdef', 3));

        self::assertStringEqualsFile($this->video(), 'abc');
    }

    public function test_a_piece_that_cannot_be_read_is_an_error(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->store->append(self::INVITATION, self::FILE.'.mp4', 0, $this->directory.'/missing', 100);
    }

    private function append(int $offset, string $bytes, int $maxBytes = 100): int
    {
        return $this->store->append(self::INVITATION, self::FILE.'.mp4', $offset, TestImages::write($this->directory, 'piece', $bytes), $maxBytes);
    }

    private function video(): string
    {
        return $this->store->path(self::INVITATION, self::FILE.'.mp4');
    }

    private function put(string $bytes, string $extension, string $mimeType): void
    {
        $this->store->put(self::INVITATION, self::FILE.'.'.$extension, TestImages::write($this->directory, 'source', $bytes), $mimeType);
    }

    private function preview(string $extension): string
    {
        return $this->store->previewPath(self::INVITATION, self::FILE.'.'.$extension);
    }

    /**
     * @return list<string>
     */
    private function stored(): array
    {
        return array_values(array_diff(scandir(\dirname($this->store->path(self::INVITATION, 'x'))) ?: [], ['.', '..']));
    }
}
