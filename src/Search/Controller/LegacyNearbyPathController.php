<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Shared\Http\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The near-me page lived at `/hochzeitslocation-in-meiner-naehe` until #64 moved it to
 * `/in-meiner-naehe`. The old path answers one 301 (R-21) and keeps the query (D4), so a shared
 * search (`?ort=…`, `?lat=…&lng=…`) still shows its result. Cached like the venue redirects (S10).
 *
 * The route has no `_csp` default: a redirect loads no map, and `nearby` stays the only route that
 * opts into the Google Maps policy.
 */
final class LegacyNearbyPathController extends AbstractController
{
    #[Route(path: ['de' => '/hochzeitslocation-in-meiner-naehe'], name: 'legacy_nearby', methods: ['GET'])]
    public function __invoke(Request $request): RedirectResponse
    {
        $response = $this->redirectToRoute('nearby', $request->query->all(), Response::HTTP_MOVED_PERMANENTLY);
        $response->setCache(PublicCache::page());

        return $response;
    }
}
