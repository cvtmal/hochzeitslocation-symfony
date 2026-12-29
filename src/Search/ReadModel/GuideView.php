<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Venues\ValueObject\VideoLink;

/**
 * One published guide `/ratgeber/{slug}` (#80, R-38).
 */
final readonly class GuideView
{
    /**
     * @param string|null                                   $intro    Markdown
     * @param string                                        $body     Markdown with H2/H3
     * @param array<string, string|list<string>>            $criteria the stored query of `/locations` for the venue list, empty for none
     * @param list<array{question: string, answer: string}> $faq      the answer is Markdown
     */
    public function __construct(
        public string $slug,
        public ?string $title,
        public ?string $metaDescription,
        public string $h1,
        public ?string $intro,
        public string $body,
        public array $criteria,
        public ?string $listHeading,
        public array $faq,
        public \DateTimeImmutable $publishedOn,
        public \DateTimeImmutable $updatedAt,
        public AuthorSummary $author,
        public ?VideoLink $video = null,
    ) {
    }
}
