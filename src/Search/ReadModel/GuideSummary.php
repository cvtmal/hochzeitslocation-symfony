<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * A published guide as the cards of `/ratgeber` and an author's page show it (#80). The card's
 * text is the meta description as plain text (P5).
 */
final readonly class GuideSummary
{
    public function __construct(
        public string $slug,
        public string $h1,
        public ?string $metaDescription,
        public \DateTimeImmutable $publishedOn,
        public string $authorName,
        public string $authorSlug,
    ) {
    }
}
