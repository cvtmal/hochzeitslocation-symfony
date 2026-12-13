<?php

declare(strict_types=1);

namespace App\Seo;

use App\Search\LandingPageUrls;
use App\Search\ReadModel\LandingPageView;
use App\Seo\ValueObject\PageMeta;
use App\Shared\Twig\SwissFormatExtension;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The meta of a landing page (#66, R-23, research D10). Title and description are the page's own
 * when staff wrote them, else `landing.title` (through TitleChain, ≤ 60) and `landing.description`
 * built from the name and the count. The page is `noindex, follow` unless it is `indexable`, holds
 * at least `%landing.min_venues%` venues and the URL has no query string; its canonical is its own
 * absolute path, or none with a query string (the request's parameters never change the list).
 */
final class LandingPageMeta
{
    public function __construct(
        private readonly TranslatorInterface $translator,
        private readonly LandingPageUrls $urls,
        private readonly TitleChain $titles,
        private readonly SwissFormatExtension $format,
    ) {
    }

    public function for(LandingPageView $page, int $count, bool $hasQuery, int $minVenues): PageMeta
    {
        $parameters = ['name' => $page->name, 'count' => (string) $count, 'formatted' => $this->format->number($count)];
        $title = null !== $page->title && '' !== trim($page->title)
            ? trim($page->title)
            : $this->titles->fit([['landing.title', $parameters], ['landing.title_short', $parameters]], $page->name);
        $description = null !== $page->metaDescription && '' !== trim($page->metaDescription)
            ? $page->metaDescription
            : $this->translator->trans('landing.description', $parameters, 'seo');

        return new PageMeta(
            $title,
            MetaDescription::fit($description),
            $hasQuery ? null : $this->urls->path($page->slug, UrlGeneratorInterface::ABSOLUTE_URL),
            $hasQuery || !$page->indexable || $count < $minVenues,
            'website',
        );
    }
}
