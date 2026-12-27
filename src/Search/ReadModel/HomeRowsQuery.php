<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use Symfony\Component\HttpFoundation\InputBag;

/**
 * The home page's rows: per landing page the first venues of its selection, in the listing's order
 * (Premium first), as the page itself shows them. A page that does not exist or lists no published
 * venue has no row. One query for the pages, one per page and one for all photos.
 */
final class HomeRowsQuery
{
    public function __construct(
        private readonly LandingPageQuery $pages,
        private readonly KnownTermsQuery $knownTerms,
        private readonly ListingQuery $listing,
    ) {
    }

    /**
     * @param list<string> $slugs
     *
     * @return list<HomeRow> in the order of the slugs
     */
    public function rows(array $slugs, int $cardsPerRow, string $locale): array
    {
        $names = [];
        $selections = [];
        foreach ($this->pages->bySlugs($slugs) as $page) {
            /** @var InputBag<string> $selection a query of `/locations` (texts and lists of texts), as the request's would be */
            $selection = new InputBag($page->selection());
            $criteria = SearchCriteria::fromQuery($selection, $this->knownTerms->all());
            // A stored query whose every value was dropped would list every venue: show no row instead.
            if ([] === $criteria->toQuery()) {
                continue;
            }
            $names[$page->slug] = $page->name;
            $selections[$page->slug] = $criteria;
        }

        $rows = [];
        foreach ($this->listing->heads($selections, $cardsPerRow, $locale) as $slug => $cards) {
            if ([] !== $cards) {
                $rows[] = new HomeRow($slug, $names[$slug], $cards);
            }
        }

        return $rows;
    }
}
