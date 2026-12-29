<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\Command\UploadArticleImage;
use App\Cms\Exception\InvalidArticleImage;
use App\Media\MediaPaths;
use App\Media\ValueObject\ImageFormat;
use App\Search\ReadModel\ArticleImageQuery;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * UploadArticleImage on the bus (#24.6): the row, the original and the variants, what a broken file leaves, the
 * audit row, and Search's read of the stored image.
 */
final class UploadArticleImageHandlerTest extends KernelTestCase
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
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'article-image-');
    }

    protected function tearDown(): void
    {
        @unlink($this->upload);
        MediaFiles::removeDirectory($this->paths->mediaRoot().'/articles');
        MediaFiles::removeDirectory($this->paths->articleImageDirectory());
        $this->rollBack();
    }

    public function test_an_image_is_stored_with_its_original_and_variants(): void
    {
        file_put_contents($this->upload, TestImages::jpeg(800, 400));

        $basename = $this->bus()->dispatch(UploadArticleImage::fromFile($this->upload, 'image/jpeg'))->last(HandledStamp::class)?->getResult();

        self::assertIsString($basename);
        self::assertSame('jpg', $this->connection->fetchOne('SELECT extension FROM article_images WHERE basename = ?', [$basename]));
        self::assertFileEquals($this->upload, $this->paths->articleImageOriginal($basename, 'jpg'));
        foreach ([360, 640] as $width) {
            self::assertFileExists($this->paths->articleImageDirectory()."/{$basename}-{$width}.jpg");
        }

        $image = (new ArticleImageQuery($this->connection))->byBasenames([$basename, 'gibt-es-nicht']);
        self::assertSame([$basename], array_keys($image));
        self::assertSame([800, 400, [360, 640]], [$image[$basename]->image->width, $image[$basename]->image->height, $image[$basename]->image->variants->widths]);
        self::assertSame("/media/articles/{$basename}-640.jpg", $image[$basename]->fallbackUrl());
        self::assertSame("/media/articles/{$basename}-360.jpg 360w, /media/articles/{$basename}-640.jpg 640w", $image[$basename]->srcset(ImageFormat::Jpeg));

        self::assertSame(
            [['command' => UploadArticleImage::class, 'subject_id' => $basename, 'changes' => '{"type": "image/jpeg"}']],
            $this->connection->fetchAllAssociative("SELECT command, subject_id, changes::text AS changes FROM admin_audit_log WHERE subject_type = 'article_image'"),
        );
    }

    public function test_a_broken_file_or_another_type_leaves_nothing(): void
    {
        file_put_contents($this->upload, 'not an image');

        foreach (['image/jpeg', 'image/gif'] as $mime) {
            try {
                $this->bus()->dispatch(UploadArticleImage::fromFile($this->upload, $mime));
                self::fail('The file should be refused.');
            } catch (HandlerFailedException $failure) {
                self::assertNotSame([], $failure->getWrappedExceptions(InvalidArticleImage::class), $mime);
            }
        }

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM article_images'));
        self::assertSame([], glob($this->paths->mediaRoot().'/articles/*') ?: []);
        self::assertSame([], glob($this->paths->articleImageDirectory().'/*') ?: []);
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get('command.bus');
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
