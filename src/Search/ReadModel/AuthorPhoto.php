<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Media\MediaPaths;
use App\Media\ValueObject\GeneratedImage;
use App\Media\ValueObject\ImageFormat;

/**
 * An author's photo (#80) as the public pages render it: the S9 variants ImageVariantGenerator
 * wrote under the upload's basename (`authors.photo->>'basename'`), and the original's size for
 * the aspect ratio. URLs come from MediaPaths::authorPhotoUrl(), as the partner logos'.
 */
final readonly class AuthorPhoto
{
    /**
     * @param list<int>         $widths  ascending
     * @param list<ImageFormat> $formats in source preference order, JPEG among them
     */
    private function __construct(
        public string $basename,
        public array $widths,
        public array $formats,
        public int $width,
        public int $height,
    ) {
    }

    /**
     * The photo of `authors.photo` (GeneratedImage::toArray() plus `basename`); null when the
     * column is empty or its shape is not that (no CHECK guards it, Author does).
     */
    public static function fromJson(mixed $json): ?self
    {
        if (!\is_string($json)) {
            return null;
        }
        $data = json_decode($json, true);
        if (!\is_array($data) || !\is_string($data['basename'] ?? null) || '' === $data['basename']) {
            return null;
        }
        try {
            $image = GeneratedImage::fromArray($data);
        } catch (\InvalidArgumentException) {
            return null;
        }

        return new self($data['basename'], $image->variants->widths, $image->variants->formats, $image->width, $image->height);
    }

    /**
     * The `srcset` of one format, every width, e.g. `/media/authors/<basename>-320.webp 320w, …`.
     */
    public function srcset(ImageFormat $format): string
    {
        return implode(', ', array_map(
            fn (int $width): string => \sprintf('%s %dw', MediaPaths::authorPhotoUrl($this->basename, $width, $format), $width),
            $this->widths,
        ));
    }

    /**
     * The formats a `<source>` is written for: every one but JPEG, which is the `<img>`'s.
     *
     * @return list<ImageFormat>
     */
    public function sourceFormats(): array
    {
        return array_values(array_filter($this->formats, static fn (ImageFormat $format): bool => ImageFormat::Jpeg !== $format));
    }

    /**
     * The `<img src>`: the smallest JPEG (an author photo is shown small).
     */
    public function fallbackUrl(): string
    {
        return MediaPaths::authorPhotoUrl($this->basename, $this->widths[0], ImageFormat::Jpeg);
    }

    /**
     * The largest JPEG, for the `image` of the author's Person (structured data). Relative.
     */
    public function largestUrl(): string
    {
        return MediaPaths::authorPhotoUrl($this->basename, $this->widths[\count($this->widths) - 1], ImageFormat::Jpeg);
    }
}
