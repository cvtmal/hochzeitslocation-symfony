<?php

declare(strict_types=1);

namespace App\Venues\Controller;

use App\Shared\Http\PublicCache;
use App\Venues\ReadModel\VenueDetailQuery;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Exception\GoneHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The venue pages lived under `/hochzeitslocation/{slug}…` until #64 moved them to `/location/{slug}…`.
 * Links, bookmarks and search results still name the old paths, so each old GET answers one 301 (R-21).
 *
 * The slug is resolved here and not left to the new route (D2): an old path with a slug from
 * `venue_slug_history` goes straight to the current slug on the new path, one hop instead of two. An
 * unknown slug is 404 and an unpublished venue 410, as `VenueDetailController` answers them. The old
 * telefon path asks no rate limiter: it reveals only the current slug, which the detail page and the
 * sitemap show anyway, and the number stays behind the limiter of `venue_phone`.
 *
 * The query is dropped (D4), as the slug 301 of `VenueDetailController` drops it. The 301 is cached
 * like that one (S10): a day for the redirect, an hour for the thrown 404 and 410.
 */
final class LegacyVenuePathController extends AbstractController
{
    public function __construct(
        private readonly VenueDetailQuery $venues,
    ) {
    }

    #[Route(path: ['de' => '/hochzeitslocation/{slug}'], name: 'legacy_venue_show', requirements: ['slug' => VenueDetailController::SLUG_REQUIREMENT], methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::MISSING_TTL)]
    public function show(Request $request, string $slug): RedirectResponse
    {
        return $this->moved('venue_show', $slug, $request);
    }

    #[Route(path: ['de' => '/hochzeitslocation/{slug}.md'], name: 'legacy_venue_markdown', requirements: ['slug' => VenueDetailController::SLUG_REQUIREMENT], methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::MISSING_TTL)]
    public function markdown(Request $request, string $slug): RedirectResponse
    {
        return $this->moved('venue_markdown', $slug, $request);
    }

    #[Route(path: ['de' => '/hochzeitslocation/{slug}/telefon'], name: 'legacy_venue_phone', requirements: ['slug' => VenueDetailController::SLUG_REQUIREMENT], methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::MISSING_TTL)]
    public function phone(Request $request, string $slug): RedirectResponse
    {
        return $this->moved('venue_phone', $slug, $request);
    }

    /**
     * S10: the 301 sets every directive here, so the attribute, which never overwrites a
     * directive the response already has, covers only the thrown 404 and 410.
     */
    private function moved(string $route, string $slug, Request $request): RedirectResponse
    {
        $match = $this->venues->resolveSlug($slug, $request->getLocale());
        if (null === $match) {
            throw new NotFoundHttpException();
        }
        if (!$match->isPublished) {
            throw new GoneHttpException();
        }

        $response = $this->redirectToRoute($route, ['slug' => $match->currentSlug], Response::HTTP_MOVED_PERMANENTLY);
        $response->setCache(PublicCache::page());

        return $response;
    }
}
