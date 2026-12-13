<?php

declare(strict_types=1);

namespace App\Seo;

use App\Search\ReadModel\ListingPage;
use App\Search\ReadModel\SearchCriteria;
use App\Seo\ValueObject\PageMeta;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * SEO-1 and SEO-4 for the full list `/locations` (#66, research D10, R-23). Only the clean URL is
 * indexable, with an absolute self canonical. Any parameter, `page` included, makes the page
 * `noindex, follow` without a canonical tag: a filter state or a numbered page is no page of its
 * own. The parsed criteria decide, so unknown parameters and empty values, which never survive
 * SearchCriteria, count as the clean URL (and its canonical names it). A numbered page keeps the
 * `listing.title_page` and `listing.description_page` texts.
 */
final class ListingMeta
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly UrlGeneratorInterface $urls,
        #[Autowire('%site.name%')]
        private readonly string $site,
    ) {
    }

    public function for(SearchCriteria $criteria, ListingPage $page): PageMeta
    {
        $clean = [] === $criteria->toQuery();
        $numbered = $page->page > 1;
        $parameters = ['site' => $this->site, 'page' => (string) $page->page];

        return new PageMeta(
            $this->translator->trans($numbered ? 'listing.title_page' : 'listing.title', $parameters, 'seo'),
            $this->translator->trans($numbered ? 'listing.description_page' : 'listing.description', $parameters, 'seo'),
            $clean ? $this->urls->generate('listing', [], UrlGeneratorInterface::ABSOLUTE_URL) : null,
            !$clean,
            'website',
        );
    }
}
