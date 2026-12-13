<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\ListingCard;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\Http\PublicCache;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\InputBag;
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
 */
final class LandingPageController extends AbstractController
{
    private const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly LandingPageQuery $pages,
        private readonly ListingQuery $listing,
        private readonly KnownTermsQuery $knownTerms,
        private readonly ClockInterface $clock,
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
            throw $this->createNotFoundException();
        }

        /** @var InputBag<string> $selection a query of `/locations` (texts and lists of texts), as the request's would be */
        $selection = new InputBag($page->selection());
        $criteria = SearchCriteria::fromQuery($selection, $this->knownTerms->all());
        $now = $this->clock->now();
        $listing = $this->listing->all($criteria, $request->getLocale());

        $response = $this->render('search/landing.html.twig', [
            'page' => $page,
            'listing' => $listing,
            'related' => $this->pages->related($page),
            'capacity' => self::capacity($listing->cards),
            'has_query' => $request->query->count() > 0,
        ]);

        return $response->setCache(PublicCache::listing($now));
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
