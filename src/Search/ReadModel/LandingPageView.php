<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Shared\ValueObject\LandingPageType;

/**
 * One row of `landing_pages` (#66) as the public pages read it: a region's page, a kind or
 * modifier page (a stored search of `/locations`) or a combination of both. The texts are
 * null or empty until staff write them; the page then shows fallbacks built from its name.
 */
final readonly class LandingPageView
{
    /**
     * @param array<string, string|list<string>>            $criteria the stored query of `/locations`, none for a region page
     * @param string|null                                   $intro    Markdown
     * @param list<array{heading: string, body: string}>    $sections at most three; the body is Markdown
     * @param list<array{question: string, answer: string}> $faq      the answer is Markdown
     */
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public LandingPageType $type,
        public ?string $regionSlug,
        public array $criteria,
        public ?string $parentSlug,
        public bool $indexable,
        public ?string $title,
        public ?string $metaDescription,
        public ?string $h1,
        public ?string $intro,
        public array $sections,
        public array $faq,
        public \DateTimeImmutable $updatedAt,
    ) {
    }

    /**
     * The venues of the page as a query of `/locations`, in `SearchCriteria::toQuery()` shape:
     * its criteria, and its region when it has one (the page's region wins over a stored
     * `region` parameter).
     *
     * @return array<string, string|list<string>>
     */
    public function selection(): array
    {
        if (null === $this->regionSlug) {
            return $this->criteria;
        }

        return ['region' => $this->regionSlug] + $this->criteria;
    }
}
