<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\LandingPageUrls;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\ListingCard;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\Http\PublicCache;
use App\Shared\Security\ContentSecurityPolicy;
use App\Shared\ValueObject\LandingPageType;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * A landing page of `landing_pages` (#66, S21): `/{slug}` and `/{region}/hochzeitssaal`, the last
 * public routes (priority -100, D1), so every other root path reaches its own controller first.
 * The list is the page's stored selection, every match on one page; the request's own query
 * string never changes it (it only makes the page `noindex, follow` without canonical, D10).
 * An unknown slug is a 404 with the kernel's `no-cache, private` (no `#[Cache]`, D2); a 200 is
 * cached until the next Zurich midnight, the day's order seed (`$now` taken before the query).
 * A former slug of a page (`landing_page_slug_history`, #76) is a 301 to its current address.
 *
 * A region's page shows a Google map of its venues beside the list (GH-98), when `GOOGLE_MAPS_JS_KEY` is set and the
 * region has a venue. The pins come from `/_search/pins`, because the page's HTML budget has no room for them. Key and
 * Map ID are in the cached HTML, so a change to either needs a purge (`docs/operations.md`).
 */
final class LandingPageController extends AbstractController
{
    private const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly LandingPageQuery $pages,
        private readonly LandingPageUrls $urls,
        private readonly ListingQuery $listing,
        private readonly KnownTermsQuery $knownTerms,
        private readonly ClockInterface $clock,
        #[Autowire('%env(default::GOOGLE_MAPS_JS_KEY)%')]
        private readonly ?string $mapsKey,
        #[Autowire('%env(default::GOOGLE_MAPS_MAP_ID)%')]
        private readonly ?string $mapId,
    ) {
    }

    #[Route(path: ['de' => '/{slug}'], name: 'listing_landing', requirements: ['slug' => self::SLUG], methods: ['GET'], priority: -100)]
    public function page(Request $request, string $slug): Response
    {
        return $this->respond($request, $slug);
    }

    #[Route(path: ['de' => '/{region}/hochzeitssaal'], name: 'listing_landing_combo', requirements: ['region' => self::SLUG], methods: ['GET'], priority: -100)]
    public function combo(Request $request, string $region): Response
    {
        return $this->respond($request, $region.'/hochzeitssaal');
    }

    private function respond(Request $request, string $slug): Response
    {
        $page = $this->pages->bySlug($slug);
        if (null === $page) {
            $current = $this->pages->currentSlugFor($slug) ?? throw $this->createNotFoundException();

            return $this->moved($this->urls->path($current));
        }

        /** @var InputBag<string> $selection a query of `/locations` (texts and lists of texts), as the request's would be */
        $selection = new InputBag($page->selection());
        $criteria = SearchCriteria::fromQuery($selection, $this->knownTerms->all());
        $now = $this->clock->now();
        $listing = $this->listing->all($criteria, $request->getLocale());

        $map = null;
        if (LandingPageType::Region === $page->type && '' !== (string) $this->mapsKey && $listing->total > 0) {
            $map = ['key' => (string) $this->mapsKey, 'id' => (string) $this->mapId, 'pins_url' => $this->generateUrl('_search_pins', $page->selection())];
            $request->attributes->set(ContentSecurityPolicy::ROUTE_ATTRIBUTE, ContentSecurityPolicy::REGION_MAP);
        }

        $response = $this->render('search/landing.html.twig', [
            'page' => $page,
            'listing' => $listing,
            'related' => $this->pages->related($page),
            'capacity' => self::capacity($listing->cards),
            'has_query' => $request->query->count() > 0,
            'map' => $map,
        ]);

        return $response->setCache(PublicCache::listing($now));
    }

    /**
     * S10: the 301 sets every directive here, as LegacyListingPathController::moved() does.
     */
    private function moved(string $url): RedirectResponse
    {
        $response = $this->redirect($url, Response::HTTP_MOVED_PERMANENTLY);
        $response->setCache(PublicCache::page());

        return $response;
    }

    /**
     * The guests the cards hold, for the placeholder introduction (R-24): the smallest minimum
     * (a card without one counts with its maximum) and the largest maximum.
     *
     * @param list<ListingCard> $cards
     *
     * @return array{min: int, max: int}|null null without a card
     */
    private static function capacity(array $cards): ?array
    {
        if ([] === $cards) {
            return null;
        }

        return [
            'min' => min(array_map(static fn (ListingCard $card): int => $card->capacityMin ?? $card->capacityMax, $cards)),
            'max' => max(array_map(static fn (ListingCard $card): int => $card->capacityMax, $cards)),
        ];
    }
}
