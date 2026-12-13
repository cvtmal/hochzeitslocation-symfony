<?php

declare(strict_types=1);

namespace App\Seo\Extension;

use App\Search\LandingPageUrls;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\LandingPageView;
use App\Shared\Extension\SitemapSource;
use App\Shared\ValueObject\SitemapUrl;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Service\ResetInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The landing pages (#66) a search engine or a language model may read: `indexable` and at
 * least `%landing.min_venues%` venues (D12, the same rule as the page's own robots tag in
 * LandingPageMeta). Adds them to `/sitemap-pages.xml` as a SitemapSource, with P8's `lastmod`,
 * and lists them for `/llms.txt`. Memoized per request; tagged kernel.reset by autoconfiguration.
 */
final class LandingPageCatalogue implements SitemapSource, ResetInterface
{
    /** @var list<array{page: LandingPageView, count: int, url: string, lastmod: \DateTimeImmutable}>|null */
    private ?array $pages = null;

    public function __construct(
        private readonly LandingPageQuery $query,
        private readonly LandingPageUrls $urls,
        private readonly TranslatorInterface $translator,
        #[Autowire('%landing.min_venues%')]
        private readonly int $minVenues,
    ) {
    }

    /**
     * By slug, so the sitemap stays stable between requests.
     */
    public function urls(): iterable
    {
        $pages = $this->pages();
        usort($pages, static fn (array $a, array $b): int => strcmp($a['page']->slug, $b['page']->slug));

        foreach ($pages as $entry) {
            yield new SitemapUrl($entry['url'], $entry['lastmod']);
        }
    }

    /**
     * Every indexable page with its venue count and absolute URL, by name.
     *
     * @return list<array{page: LandingPageView, count: int, url: string, lastmod: \DateTimeImmutable}>
     */
    public function pages(): array
    {
        if (null !== $this->pages) {
            return $this->pages;
        }

        $pages = array_map(
            fn (array $entry): array => $entry + ['url' => $this->urls->path($entry['page']->slug, UrlGeneratorInterface::ABSOLUTE_URL)],
            $this->query->indexable($this->minVenues),
        );
        $collator = new \Collator($this->translator->getLocale());
        usort($pages, static fn (array $a, array $b): int => (int) $collator->compare($a['page']->name, $b['page']->name)
            ?: strcmp($a['page']->slug, $b['page']->slug));

        return $this->pages = $pages;
    }

    public function reset(): void
    {
        $this->pages = null;
    }
}
