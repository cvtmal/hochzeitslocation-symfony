<?php

declare(strict_types=1);

namespace App\Seo;

use App\Shared\Extension\SitemapSource;
use App\Shared\ValueObject\SitemapUrl;
use App\Venues\ReadModel\VenueSitemapQuery;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Every URL of the sitemap that is not a venue. The home page (#36) comes first, so
 * `bin/warm-cache` reaches it right after the listing; it shows venues, so it shares the
 * listing's `lastmod`. Then every tagged SitemapSource by priority (#66: the landing pages; then
 * Portal's `/fuer-locations`, priority -10), the near-me
 * page (#52) with the listing's `lastmod`, since it shows venues, and the legal pages (#18)
 * last, without `lastmod`: their text changes only with a deploy, and no date of it is stored.
 */
final class PagesSitemap
{
    private const array LEGAL_ROUTES = ['impressum', 'datenschutz', 'agb'];

    /**
     * @param iterable<SitemapSource> $sources
     */
    public function __construct(
        private readonly UrlGeneratorInterface $urls,
        private readonly VenueSitemapQuery $venues,
        #[AutowireIterator('seo.sitemap_source')]
        private readonly iterable $sources,
    ) {
    }

    /**
     * @return list<SitemapUrl>
     */
    public function urls(): array
    {
        $newest = $this->venues->newestChange();
        $urls = [
            new SitemapUrl($this->urls->generate('home', [], UrlGeneratorInterface::ABSOLUTE_URL), $newest),
            new SitemapUrl($this->urls->generate('listing', [], UrlGeneratorInterface::ABSOLUTE_URL), $newest),
        ];

        foreach ($this->sources as $source) {
            foreach ($source->urls() as $url) {
                $urls[] = $url;
            }
        }

        $urls[] = new SitemapUrl($this->urls->generate('nearby', [], UrlGeneratorInterface::ABSOLUTE_URL), $newest);

        foreach (self::LEGAL_ROUTES as $route) {
            $urls[] = new SitemapUrl($this->urls->generate($route, [], UrlGeneratorInterface::ABSOLUTE_URL), null);
        }

        return $urls;
    }
}
