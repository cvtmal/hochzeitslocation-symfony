<?php

declare(strict_types=1);

namespace App\Seo\Extension;

use App\Search\LandingPageHeading;
use App\Search\LandingPageUrls;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\LandingPageView;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Seo\LandingPageMeta;
use App\Shared\Extension\LandingPagePreview;
use App\Shared\ValueObject\LandingPageFacts;
use App\Shared\ValueObject\LandingPageType;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * LandingPagePreview (#76) on the public side's own pieces: a page's selection counted by the
 * listing's filter (ListingSql, as LandingPageQuery::indexable() and the page's own list do),
 * its path from LandingPageUrls, title and description from LandingPageMeta, and the default h1
 * from LandingPageHeading. One count statement per page.
 */
final class LandingPagePreviewProvider implements LandingPagePreview
{
    public function __construct(
        private readonly LandingPageQuery $pages,
        private readonly ListingQuery $listing,
        private readonly KnownTermsQuery $knownTerms,
        private readonly LandingPageUrls $urls,
        private readonly LandingPageMeta $meta,
        private readonly LandingPageHeading $heading,
        #[Autowire('%landing.min_venues%')]
        private readonly int $minVenues,
    ) {
    }

    public function venueCounts(): array
    {
        $counts = [];
        foreach ($this->pages->all() as $page) {
            $counts[$page->slug] = $this->count($page);
        }

        return $counts;
    }

    public function facts(string $slug, string $name, LandingPageType $type, ?string $regionSlug, array $criteria): LandingPageFacts
    {
        $page = new LandingPageView(
            id: '',
            slug: $slug,
            name: $name,
            type: $type,
            regionSlug: $regionSlug,
            criteria: $criteria,
            parentSlug: null,
            indexable: true,
            title: null,
            metaDescription: null,
            h1: null,
            intro: null,
            sections: [],
            faq: [],
            updatedAt: new \DateTimeImmutable('@0'),
        );
        $count = $this->count($page);
        $meta = $this->meta->for($page, $count, false, $this->minVenues);

        return new LandingPageFacts(
            $this->urls->path($slug),
            $count,
            $meta->title,
            $meta->description,
            $this->heading->for($page),
        );
    }

    private function count(LandingPageView $page): int
    {
        /** @var InputBag<string> $selection a query of `/locations` (texts and lists of texts), as the request's would be */
        $selection = new InputBag($page->selection());

        return $this->listing->count(SearchCriteria::fromQuery($selection, $this->knownTerms->all()));
    }
}
