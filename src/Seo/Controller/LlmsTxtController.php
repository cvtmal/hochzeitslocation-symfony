<?php

declare(strict_types=1);

namespace App\Seo\Controller;

use App\Search\ReadModel\CuratedListQuery;
use App\Search\ReadModel\LandingPageView;
use App\Seo\Extension\LandingPageCatalogue;
use App\Seo\MarkdownText;
use App\Shared\Http\PublicCache;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\ValueObject\LandingPageType;
use App\Venues\ReadModel\VenueSitemapQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/llms.txt` (llmstxt.org): the site's summary and every page a language model should read,
 * each venue as its Markdown view. Venues are the sitemap's published venues and landing pages
 * the sitemap's ones (`indexable`, at least `%landing.min_venues%` venues), so every link
 * answers 200: regions (the combination page with them), kinds, modifiers (#66). Cached like the
 * sitemaps; every purge empties the whole store, so it needs no purge of its own. The curated
 * list (#81) is linked by the sitemap's rule as well: only while it is indexable.
 */
final class LlmsTxtController extends AbstractController
{
    public function __construct(
        private readonly VenueSitemapQuery $venues,
        private readonly LandingPageCatalogue $landingPages,
        private readonly CuratedListQuery $curated,
        #[Autowire('%site.name%')]
        private readonly string $siteName,
    ) {
    }

    #[Route('/llms.txt', name: 'llms_txt', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    #[Cache(public: true, smaxage: PublicCache::PAGE_TTL, staleWhileRevalidate: PublicCache::STALE_TTL, staleIfError: PublicCache::STALE_TTL)]
    public function __invoke(): Response
    {
        $pages = $this->landingPages->pages();

        $body = $this->renderView('seo/llms.txt.twig', [
            'site_name' => $this->siteName,
            'regions' => self::ofType($pages, LandingPageType::Region, LandingPageType::Combo),
            'kinds' => self::ofType($pages, LandingPageType::Kind),
            'modifiers' => self::ofType($pages, LandingPageType::Modifier),
            'venues' => $this->venues->index(),
            'curated_indexable' => $this->curated->isIndexable(),
        ]);

        return new Response(MarkdownText::tidy($body), headers: ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @param list<array{page: LandingPageView, count: int, url: string, lastmod: \DateTimeImmutable}> $pages
     *
     * @return list<array{page: LandingPageView, count: int, url: string, lastmod: \DateTimeImmutable}>
     */
    private static function ofType(array $pages, LandingPageType ...$types): array
    {
        return array_values(array_filter($pages, static fn (array $entry): bool => \in_array($entry['page']->type, $types, true)));
    }
}
