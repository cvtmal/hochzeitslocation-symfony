<?php

declare(strict_types=1);

namespace App\Tests\Unit\Media;

use App\Media\MediaPaths;
use App\Media\ValueObject\ImageFormat;
use PHPUnit\Framework\TestCase;

final class MediaPathsPartnerTest extends TestCase
{
    private const string ID = '019b1a2c-0000-7000-8000-000000000001';

    public function test_the_original_lies_under_the_media_root(): void
    {
        $paths = new MediaPaths('/srv/media/', '/srv/public/media');

        self::assertSame('/srv/media/partners/'.self::ID.'.png', $paths->partnerLogoOriginal(self::ID, 'png'));
    }

    public function test_the_variants_lie_under_the_public_directory(): void
    {
        $paths = new MediaPaths('/srv/media', '/srv/public/media/');

        self::assertSame('/srv/public/media/partners', $paths->partnerLogoDirectory());
    }

    public function test_the_url_names_the_variant_the_generator_writes(): void
    {
        self::assertSame('/media/partners/'.self::ID.'-360.jpg', MediaPaths::partnerLogoUrl(self::ID, 360, ImageFormat::Jpeg));
        self::assertSame('/media/partners/'.self::ID.'-640.avif', MediaPaths::partnerLogoUrl(self::ID, 640, ImageFormat::Avif));
    }

    public function test_an_author_photo_lies_under_its_own_directories(): void
    {
        $paths = new MediaPaths('/srv/media/', '/srv/public/media/');

        self::assertSame('/srv/media/authors/'.self::ID.'.webp', $paths->authorPhotoOriginal(self::ID, 'webp'));
        self::assertSame('/srv/public/media/authors', $paths->authorPhotoDirectory());
        self::assertSame('/media/authors/'.self::ID.'-360.webp', MediaPaths::authorPhotoUrl(self::ID, 360, ImageFormat::Webp));
    }

    public function test_an_article_image_lies_under_its_own_directories(): void
    {
        $paths = new MediaPaths('/srv/media/', '/srv/public/media/');

        self::assertSame('/srv/media/articles/'.self::ID.'.jpg', $paths->articleImageOriginal(self::ID, 'jpg'));
        self::assertSame('/srv/public/media/articles', $paths->articleImageDirectory());
        self::assertSame('/media/articles/'.self::ID.'-960.avif', MediaPaths::articleImageUrl(self::ID, 960, ImageFormat::Avif));
    }
}
