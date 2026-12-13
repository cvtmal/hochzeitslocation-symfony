<?php

declare(strict_types=1);

namespace App\Shared\Extension;

use App\Shared\ValueObject\SitemapUrl;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Pages a module adds to `/sitemap-pages.xml` (#66, D12). Implement it in a module's `Extension`
 * layer; autoconfiguration tags it and `Seo\PagesSitemap` lists every source's URLs after the
 * listing, by `#[AsTaggedItem(priority: …)]`, highest first (default 0). Shared holds the contract because the page types
 * live in modules (Search) that may not depend on Seo.
 */
#[AutoconfigureTag('seo.sitemap_source')]
interface SitemapSource
{
    /**
     * Only pages that answer 200 and are indexable; every URL absolute.
     *
     * @return iterable<SitemapUrl>
     */
    public function urls(): iterable;
}
