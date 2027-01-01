<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\NearbyPins;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\NearbyVenuesQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\Http\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pins of a region page's map (GH-98): `GET /_search/pins?<listing query>` → the JSON of `NearbyPins`, every
 * matching venue with coordinates. Same query string and codec as the listing; invalid values are ignored.
 * Unlocalized, noindex, no session, publicly cacheable (S10).
 */
final class PinsController extends AbstractController
{
    public function __construct(
        private readonly NearbyVenuesQuery $venues,
        private readonly NearbyPins $pins,
        private readonly KnownTermsQuery $knownTerms,
    ) {
    }

    #[Route('/_search/pins', name: '_search_pins', methods: ['GET'])]
    #[Cache(maxage: PublicCache::COUNT_BROWSER_TTL, smaxage: PublicCache::PAGE_TTL, public: true, staleWhileRevalidate: PublicCache::STALE_TTL)]
    public function __invoke(Request $request): JsonResponse
    {
        $criteria = SearchCriteria::fromQuery($request->query, $this->knownTerms->all());
        $locale = $request->getLocale();

        return JsonResponse::fromJsonString(
            $this->pins->json($this->venues->matching($criteria, $locale), $locale),
            headers: ['X-Robots-Tag' => 'noindex'],
        );
    }
}
