<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One uploaded article image in the back office's list (#24.6). `thumbnailUrl` is the smallest
 * JPEG variant, `width` and `height` the original's size.
 */
final readonly class ArticleImageRow
{
    public function __construct(
        public string $basename,
        public string $thumbnailUrl,
        public int $width,
        public int $height,
        public \DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * The address an article's Markdown names the image by: `![Beschreibung](bild:<basename>)`.
     */
    public function source(): string
    {
        return 'bild:'.$this->basename;
    }
}
