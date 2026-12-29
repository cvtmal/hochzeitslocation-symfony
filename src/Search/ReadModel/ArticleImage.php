<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Media\MediaPaths;
use App\Media\ValueObject\GeneratedImage;
use App\Media\ValueObject\ImageFormat;
use App\Media\ValueObject\ShareImage;

/**
 * An uploaded image in an article's text (#24.6) as the public pages render it: the S9 variants
 * under `article_images.basename`, and the original's size for the aspect ratio. The cover of an
 * Erfahrungsbericht (#22) is one too. The shape of AuthorPhoto.
 */
final readonly class ArticleImage
{
    /** The `src` fallback is the largest JPEG up to this width; every current browser takes the `srcset`. */
    private const int FALLBACK_WIDTH = 960;

    public function __construct(
        public string $basename,
        public GeneratedImage $image,
    ) {
    }

    /**
     * The image of `expert_reports.cover` (GeneratedImage::toArray() plus `basename`); null when
     * the column is empty or its shape is not that.
     */
    public static function fromJson(mixed $json): ?self
    {
        $data = \is_string($json) ? json_decode($json, true) : null;
        if (!\is_array($data) || !\is_string($data['basename'] ?? null) || '' === $data['basename']) {
            return null;
        }
        try {
            return new self($data['basename'], GeneratedImage::fromArray($data));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * The JPEG for `og:image` and JSON-LD, as `Picture::shareImage()`.
     */
    public function shareImage(): ShareImage
    {
        $width = $this->image->variants->shareWidth();

        return new ShareImage(
            MediaPaths::articleImageUrl($this->basename, $width, ImageFormat::Jpeg),
            $width,
            (int) round($this->image->height * $width / $this->image->width),
        );
    }

    /**
     * The `srcset` of one format, every width, e.g. `/media/articles/<basename>-360.webp 360w, …`.
     */
    public function srcset(ImageFormat $format): string
    {
        return implode(', ', array_map(
            fn (int $width): string => \sprintf('%s %dw', MediaPaths::articleImageUrl($this->basename, $width, $format), $width),
            $this->image->variants->widths,
        ));
    }

    /**
     * The formats a `<source>` is written for: every one but JPEG, which is the `<img>`'s.
     *
     * @return list<ImageFormat>
     */
    public function sourceFormats(): array
    {
        return array_values(array_filter($this->image->variants->formats, static fn (ImageFormat $format): bool => ImageFormat::Jpeg !== $format));
    }

    public function fallbackUrl(): string
    {
        $small = array_filter($this->image->variants->widths, static fn (int $width): bool => $width <= self::FALLBACK_WIDTH);

        return MediaPaths::articleImageUrl($this->basename, [] === $small ? $this->image->variants->smallest() : max($small), ImageFormat::Jpeg);
    }
}
