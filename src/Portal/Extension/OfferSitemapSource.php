<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Shared\Extension\SitemapSource;
use App\Shared\ValueObject\SitemapUrl;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Adds `/fuer-locations` (#67) to `/sitemap-pages.xml`. Without `lastmod`, like the legal pages: its text
 * changes with a deploy or a text block, and neither date is worth a query. The negative priority puts it
 * after the landing pages, whatever order the container scans the modules in.
 */
#[AsTaggedItem(priority: -10)]
final readonly class OfferSitemapSource implements SitemapSource
{
    public function __construct(
        private UrlGeneratorInterface $urls,
    ) {
    }

    public function urls(): iterable
    {
        yield new SitemapUrl($this->urls->generate('portal_offer', [], UrlGeneratorInterface::ABSOLUTE_URL), null);
    }
}
