<?php

declare(strict_types=1);

namespace App\Search\Extension;

use App\Search\ReadModel\CuratedListQuery;
use App\Shared\Extension\SitemapSource;
use App\Shared\ValueObject\SitemapUrl;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Adds `/die-schoensten-hochzeitslocations` (#81) to `/sitemap-pages.xml` while the page is indexable
 * (at least `%landing.min_venues%` visible entries, D6), the same rule as its robots tag. Without
 * `lastmod`, like `/fuer-locations`. Its priority puts it after `/fuer-locations` (-10).
 */
#[AsTaggedItem(priority: -20)]
final readonly class CuratedListSitemapSource implements SitemapSource
{
    public function __construct(
        private CuratedListQuery $curated,
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function urls(): iterable
    {
        if ($this->curated->isIndexable()) {
            yield new SitemapUrl($this->urls->generate('curated_list', [], UrlGeneratorInterface::ABSOLUTE_URL), null);
        }
    }
}
