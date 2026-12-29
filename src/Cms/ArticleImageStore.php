<?php

declare(strict_types=1);

namespace App\Cms;

use App\Media\Exception\MissingOriginal;
use App\Media\Exception\UnreadableImage;
use App\Media\ImageVariantGenerator;
use App\Media\MediaPaths;
use App\Media\ValueObject\GeneratedImage;

/**
 * Stores one uploaded image of an article (#24.6) or a report's cover (#22) through the S9
 * pipeline: the original to `MEDIA_ROOT/articles/<basename>.<ext>`, the variants to
 * `public/media/articles`. The basename is fresh per upload, so a URL never changes its picture.
 */
final class ArticleImageStore
{
    public function __construct(
        private readonly ImageVariantGenerator $generator,
        private readonly MediaPaths $paths,
    ) {
    }

    /**
     * Copies the original, writes the variants and drops the copy again when the generator fails.
     *
     * @throws MissingOriginal|UnreadableImage when the file is no image the generator can read
     */
    public function store(string $upload, string $basename, string $extension): GeneratedImage
    {
        $original = $this->paths->articleImageOriginal($basename, $extension);
        $directory = \dirname($original);
        if (!is_dir($directory) && !@mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new \RuntimeException(\sprintf('Cannot create "%s".', $directory));
        }
        if (!@copy($upload, $original)) {
            throw new \RuntimeException(\sprintf('Cannot copy the image to "%s".', $original));
        }

        try {
            return $this->generator->generate($original, $this->paths->articleImageDirectory(), $basename);
        } catch (\Throwable $failure) {
            @unlink($original);

            throw $failure;
        }
    }
}
