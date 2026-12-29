<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One Erfahrungsbericht as the back office's editor shows it (#22). `publishedOn` is `Y-m-d`
 * (null: a draft), `coverUrl` the smallest JPEG variant of the cover, `loadedAt` the stale token,
 * `updated_at` in Unix seconds.
 */
final readonly class ExpertReportEditorRow
{
    public function __construct(
        public string $id,
        public string $slug,
        public ?string $title,
        public ?string $metaDescription,
        public string $h1,
        public ?string $intro,
        public string $body,
        public ?string $quote,
        public ?string $videoUrl,
        public ?string $coverUrl,
        public int $venueNumber,
        public string $venueName,
        public string $authorId,
        public ?string $publishedOn,
        public string $loadedAt,
    ) {
    }

    public function hasCover(): bool
    {
        return null !== $this->coverUrl;
    }
}
