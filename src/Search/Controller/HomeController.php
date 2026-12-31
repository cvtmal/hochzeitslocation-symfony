<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\LandingPageHeading;
use App\Search\ReadModel\GuideQuery;
use App\Search\ReadModel\HomeHero;
use App\Search\ReadModel\HomeHeroQuery;
use App\Search\ReadModel\HomeRow;
use App\Search\ReadModel\HomeRowsQuery;
use App\Search\ReadModel\HomeTilePhotosQuery;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\LandingPageView;
use App\Search\ReadModel\ListingCard;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Search\ValueObject\GuestBand;
use App\Search\ValueObject\HomeCategory;
use App\Shared\Http\PublicCache;
use App\Venues\ValueObject\VenueKind;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The home page `/` (#36): hero with the search ("Wo?", kind, guests; a GET form to the resolver
 * `home_search`, #72, so it works without JS), category tiles, Spotlight, a row of venues per
 * most-searched landing page, the newest guides and a picture tile per region (#66). No session, publicly cacheable (S10). Its lifetime is `PublicCache::listing()`, not
 * `page()`: Spotlight is the head of the listing in LP-4's order, so it ends with the day's order
 * seed at the next Zurich midnight. There is no `#[Cache]`, because nothing here throws.
 */
final class HomeController extends AbstractController
{
    private const int SPOTLIGHT = 3;
    private const int SPOTLIGHT_PHOTOS = 1;
    private const int CARDS_PER_ROW = 8;
    private const int GUIDES = 3;

    /**
     * The landing pages with a row of venues, in the page's order: Zürich and Vierwaldstättersee lead, the others
     * stand most searched first (Ahrefs, December 2026).
     */
    private const array ROW_PAGES = [
        'zuerich',
        'vierwaldstaettersee',
        'am-see',
        'bodensee',
        'luzern',
        'bern',
        'zuerichsee',
        'basel',
        'schloss',
    ];

    /**
     * The landing page of each tile (#66, seeded slugs; `hotel` goes to the page "mit
     * Übernachtung"). Every HomeCategory has one; a new case without a page fails PHPStan
     * here and links `listing` with `kind[]` instead (D19).
     */
    private const array CATEGORY_PAGES = [
        'castle' => 'schloss',
        'hall' => 'hochzeitssaal',
        'restaurant' => 'restaurant',
        'winery' => 'weingut',
        'hotel' => 'mit-uebernachtung',
    ];

    /** The search form's kind select (#72, R-28): these ten, in this order. */
    private const array SEARCH_KINDS = [
        VenueKind::Hall,
        VenueKind::Restaurant,
        VenueKind::Hotel,
        VenueKind::Castle,
        VenueKind::FarmBarn,
        VenueKind::Winery,
        VenueKind::Villa,
        VenueKind::Ship,
        VenueKind::GardenPavilion,
        VenueKind::MountainLodge,
    ];

    public function __construct(
        private readonly ListingQuery $listing,
        private readonly HomeHeroQuery $hero,
        private readonly LandingPageQuery $landingPages,
        private readonly HomeRowsQuery $rows,
        private readonly HomeTilePhotosQuery $tilePhotos,
        private readonly LandingPageHeading $heading,
        private readonly GuideQuery $guides,
        private readonly ClockInterface $clock,
        #[Autowire('%home.hero_photo%')]
        private readonly string $heroPhoto,
    ) {
    }

    #[Route(path: ['de' => '/'], name: 'home', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        // Before the query, which takes its day seed then: a render crossing midnight must not
        // store yesterday's order with a full day's lifetime.
        $now = $this->clock->now();
        $locale = $request->getLocale();
        $cards = $this->listing->first(self::SPOTLIGHT, self::SPOTLIGHT_PHOTOS, $locale);

        $response = $this->render('search/home.html.twig', [
            'cards' => $cards,
            // The hero's «Über {n}»: published venues, rounded down to the hundred.
            'venue_count' => intdiv($this->listing->count(SearchCriteria::none()), 100) * 100,
            'hero' => $this->hero->photo($this->heroPhoto, $locale) ?? HomeHero::fromCards($cards),
            'categories' => $this->categories(),
            'tile_photos' => $this->tilePhotos->photos(),
            'rows' => $this->rows($locale),
            'guides' => $this->guides->published($now, self::GUIDES),
            'regions' => $this->regions(),
            'search_kinds' => self::SEARCH_KINDS,
            'guest_bands' => GuestBand::cases(),
        ]);

        return $response->setCache(PublicCache::listing($now));
    }

    /**
     * @return list<array{category: HomeCategory, href: string}>
     */
    private function categories(): array
    {
        return array_map(
            fn (HomeCategory $category): array => [
                'category' => $category,
                'href' => $this->generateUrl('listing_landing', ['slug' => self::CATEGORY_PAGES[$category->value]]),
            ],
            HomeCategory::cases(),
        );
    }

    /**
     * A page without a published venue has no row, so the list can be shorter than ROW_PAGES.
     * `heading` is the page's own h1, the row's title; `label` is its short name.
     *
     * @return list<array{slug: string, label: string, heading: string, href: string, cards: non-empty-list<ListingCard>}>
     */
    private function rows(string $locale): array
    {
        return array_map(
            fn (HomeRow $row): array => [
                'slug' => $row->page->slug,
                'label' => $row->page->name,
                'heading' => $this->heading->for($row->page),
                'href' => $this->generateUrl('listing_landing', ['slug' => $row->page->slug]),
                'cards' => $row->cards,
            ],
            $this->rows->rows(self::ROW_PAGES, self::CARDS_PER_ROW, $locale),
        );
    }

    /**
     * The regions' landing pages, by name, for the picture tiles; `illustration` is the picture's slug.
     *
     * @return list<array{label: string, href: string, illustration: ?string}>
     */
    private function regions(): array
    {
        return array_map(
            fn (LandingPageView $page): array => [
                'label' => $page->name,
                'href' => $this->generateUrl('listing_landing', ['slug' => $page->slug]),
                'illustration' => $page->illustration(),
            ],
            $this->landingPages->regions(),
        );
    }
}
