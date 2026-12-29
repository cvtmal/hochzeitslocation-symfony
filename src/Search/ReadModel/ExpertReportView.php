<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Venues\ValueObject\VideoLink;

/**
 * One published Erfahrungsbericht `/profi-empfehlungen/{slug}` (#22). `venueNumber` names the one
 * venue it is about, published or not.
 */
final readonly class ExpertReportView
{
    /**
     * @param string|null $intro Markdown
     * @param string      $body  Markdown with H2/H3 and `bild:` images
     */
    public function __construct(
        public string $slug,
        public ?string $title,
        public ?string $metaDescription,
        public string $h1,
        public ?string $intro,
        public string $body,
        public ?VideoLink $video,
        public ?ArticleImage $cover,
        public int $venueNumber,
        public \DateTimeImmutable $publishedOn,
        public \DateTimeImmutable $updatedAt,
        public AuthorSummary $author,
    ) {
    }
}
