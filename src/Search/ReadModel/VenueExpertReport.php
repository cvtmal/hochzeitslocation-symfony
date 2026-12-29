<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * One Erfahrungsbericht in the section «Das sagen Hochzeitsprofis» of its venue's profile (#22):
 * the quote, or without one the cover, then who says it.
 */
final readonly class VenueExpertReport
{
    public function __construct(
        public string $slug,
        public string $h1,
        public ?string $quote,
        public ?ArticleImage $cover,
        public bool $hasVideo,
        public string $authorName,
        public ?string $authorRole,
    ) {
    }
}
