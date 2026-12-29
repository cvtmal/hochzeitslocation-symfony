<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

/**
 * A published Erfahrungsbericht as the cards of `/profi-empfehlungen` and an author's page show
 * it (#22). The card's text is the meta description as plain text.
 */
final readonly class ExpertReportSummary
{
    public function __construct(
        public string $slug,
        public string $h1,
        public ?string $metaDescription,
        public \DateTimeImmutable $publishedOn,
        public string $authorName,
        public ?string $authorRole,
        public ?ArticleImage $cover,
    ) {
    }
}
