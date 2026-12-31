<?php

declare(strict_types=1);

namespace App\Media;

use App\Media\Exception\InvalidMediaPath;
use App\Media\ValueObject\ImageFormat;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Where media lives (S9): originals under MEDIA_ROOT (`app.media_root`), generated variants
 * and published PDFs under `app.media_public_dir` (public/media; in test
 * test-media/public in the cache directory), served by nginx as `/media/<venue-number>/…`.
 */
final class MediaPaths
{
    public const string URL_PREFIX = '/media';

    public function __construct(
        #[Autowire('%app.media_root%')]
        private readonly string $mediaRoot,
        #[Autowire('%app.media_public_dir%')]
        private readonly string $publicDirectory,
    ) {
    }

    /**
     * The absolute path of an original stored as `venue_photos.original_path` or `venue_documents.path`.
     *
     * @throws InvalidMediaPath for an empty or absolute path, a ".." segment, a backslash or a NUL byte
     */
    public function original(string $relativePath): string
    {
        if ('' === $relativePath
            || str_starts_with($relativePath, '/')
            || str_contains($relativePath, '\\')
            || str_contains($relativePath, "\0")
            || \in_array('..', explode('/', $relativePath), true)
        ) {
            throw InvalidMediaPath::forPath($relativePath);
        }

        return rtrim($this->mediaRoot, '/').'/'.$relativePath;
    }

    public function photoDirectory(int $venueNumber): string
    {
        return \sprintf('%s/%d', rtrim($this->publicDirectory, '/'), $venueNumber);
    }

    public function variantFile(int $venueNumber, string $photoId, int $width, ImageFormat $format): string
    {
        return \sprintf('%s/%s-%d.%s', $this->photoDirectory($venueNumber), $photoId, $width, $format->value);
    }

    public function documentFile(int $venueNumber, string $documentId): string
    {
        return \sprintf('%s/%s.pdf', $this->photoDirectory($venueNumber), $documentId);
    }

    public static function documentUrl(int $venueNumber, string $documentId): string
    {
        return \sprintf('%s/%d/%s.pdf', self::URL_PREFIX, $venueNumber, $documentId);
    }

    /**
     * The original of a partner's logo (#84): `<media_root>/partners/<id>.<ext>`.
     */
    public function partnerLogoOriginal(string $id, string $extension): string
    {
        return \sprintf('%s/partners/%s.%s', rtrim($this->mediaRoot, '/'), $id, $extension);
    }

    /**
     * Where a partner logo's variants live: `<public dir>/partners`, served as `/media/partners/…`.
     */
    public function partnerLogoDirectory(): string
    {
        return rtrim($this->publicDirectory, '/').'/partners';
    }

    /**
     * The URL of one variant ImageVariantGenerator::generate() wrote into partnerLogoDirectory() under the basename `$id`.
     */
    public static function partnerLogoUrl(string $id, int $width, ImageFormat $format): string
    {
        return \sprintf('%s/partners/%s-%d.%s', self::URL_PREFIX, $id, $width, $format->value);
    }

    /**
     * The original of an author's photo (#80): `<media_root>/authors/<basename>.<ext>`. The
     * basename is fresh per upload, so a replaced photo never shares a URL with the old one.
     */
    public function authorPhotoOriginal(string $basename, string $extension): string
    {
        return \sprintf('%s/authors/%s.%s', rtrim($this->mediaRoot, '/'), $basename, $extension);
    }

    /**
     * Where an author photo's variants live: `<public dir>/authors`, served as `/media/authors/…`.
     */
    public function authorPhotoDirectory(): string
    {
        return rtrim($this->publicDirectory, '/').'/authors';
    }

    /**
     * The URL of one variant ImageVariantGenerator::generate() wrote into authorPhotoDirectory() under `$basename`.
     */
    public static function authorPhotoUrl(string $basename, int $width, ImageFormat $format): string
    {
        return \sprintf('%s/authors/%s-%d.%s', self::URL_PREFIX, $basename, $width, $format->value);
    }

    /**
     * The original of an article's image (#24.6): `<media_root>/articles/<basename>.<ext>`, the
     * basename fresh per upload.
     */
    public function articleImageOriginal(string $basename, string $extension): string
    {
        return \sprintf('%s/articles/%s.%s', rtrim($this->mediaRoot, '/'), $basename, $extension);
    }

    /**
     * Where an article image's variants live: `<public dir>/articles`, served as `/media/articles/…`.
     */
    public function articleImageDirectory(): string
    {
        return rtrim($this->publicDirectory, '/').'/articles';
    }

    /**
     * The URL of one variant ImageVariantGenerator::generate() wrote into articleImageDirectory() under `$basename`.
     */
    public static function articleImageUrl(string $basename, int $width, ImageFormat $format): string
    {
        return \sprintf('%s/articles/%s-%d.%s', self::URL_PREFIX, $basename, $width, $format->value);
    }

    public function mediaRoot(): string
    {
        return $this->mediaRoot;
    }

    public function publicDirectory(): string
    {
        return $this->publicDirectory;
    }
}
