<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Portal\ReadModel\PartnerList;
use App\Shared\Extension\SitemapSource;
use App\Shared\ValueObject\SitemapUrl;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Adds the badge page `/backlink` and, once a partner is approved, `/partner` (#84) to `/sitemap-pages.xml`.
 * `/backlink` has no `lastmod`, like `/fuer-locations`; `/partner` takes the newest approval. Without an approved
 * partner `/partner` is only the empty state, so it stays out. The priority puts both after `/fuer-locations` (-10).
 */
#[AsTaggedItem(priority: -20)]
final readonly class PartnerPagesSitemapSource implements SitemapSource
{
    public function __construct(
        private UrlGeneratorInterface $urls,
        private PartnerList $partners,
    ) {
    }

    public function urls(): iterable
    {
        yield new SitemapUrl($this->urls->generate('portal_backlink', [], UrlGeneratorInterface::ABSOLUTE_URL), null);

        $lastChange = $this->partners->lastChange();
        if (null !== $lastChange) {
            yield new SitemapUrl($this->urls->generate('portal_partners', [], UrlGeneratorInterface::ABSOLUTE_URL), $lastChange);
        }
    }
}
