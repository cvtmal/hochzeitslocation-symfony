<?php

declare(strict_types=1);

namespace App\Search\Controller;

use App\Search\LandingPageUrls;
use App\Search\LegacyLandingTargets;
use App\Search\ReadModel\LegacyTownLookup;
use App\Shared\Http\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The full list lived at `/hochzeitslocations` until #66 moved it to `/locations`, and v1's landing
 * pages lived under it: a canton or a kind one segment down, a town two (#17). Each old GET answers
 * one 301 (R-21, research D15), cached like the venue redirects (S10), as LegacyVenuePathController:
 * a day for the 301, an hour for the thrown 404.
 *
 * The plain list keeps its query, so a shared filter state still shows its result. A landing path
 * drops it: the target is a page of its own or a filter state that the old query would change.
 */
final class LegacyListingPathController extends AbstractController
{
    private const string SLUG = '[a-z0-9]+(?:-[a-z0-9]+)*';

    public function __construct(
        private readonly LandingPageUrls $landingUrls,
        private readonly LegacyTownLookup $towns,
    ) {
    }

    #[Route(path: ['de' => '/hochzeitslocations'], name: 'legacy_listing', methods: ['GET'])]
    public function __invoke(Request $request): RedirectResponse
    {
        return $this->moved($this->generateUrl('listing', $request->query->all()));
    }

    /**
     * A canton goes to its region page or to the list with the canton filter; a kind to its page or
     * to the list with the kind filter (LegacyLandingTargets).
     */
    #[Route(path: ['de' => '/hochzeitslocations/{slug}'], name: 'legacy_listing_landing', requirements: ['slug' => self::SLUG], methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::MISSING_TTL)]
    public function landing(string $slug): RedirectResponse
    {
        if (isset(LegacyLandingTargets::CANTON_REGION[$slug])) {
            return $this->moved($this->landingUrls->path(LegacyLandingTargets::CANTON_REGION[$slug]));
        }
        if (isset(LegacyLandingTargets::CANTON_FILTER[$slug])) {
            return $this->moved($this->generateUrl('listing', ['canton' => LegacyLandingTargets::CANTON_FILTER[$slug]]));
        }

        $kind = LegacyLandingTargets::KIND_SLUGS[$slug] ?? null;
        if (null === $kind) {
            throw new NotFoundHttpException();
        }

        $page = LegacyLandingTargets::KIND_PAGE[$kind] ?? null;

        return $this->moved(null !== $page
            ? $this->landingUrls->path($page)
            : $this->generateUrl('listing', ['kind' => [$kind]]));
    }

    /**
     * A town page goes to the list with that town alone (`radius=0`), the place filter it stood for.
     */
    #[Route(path: ['de' => '/hochzeitslocations/{canton}/{town}'], name: 'legacy_listing_town', requirements: ['canton' => self::SLUG, 'town' => self::SLUG], methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::MISSING_TTL)]
    public function town(string $canton, string $town): RedirectResponse
    {
        $id = $this->towns->id($canton, $town);
        if (null === $id) {
            throw new NotFoundHttpException();
        }

        return $this->moved($this->generateUrl('listing', ['place' => $id, 'radius' => 0]));
    }

    /**
     * S10: the 301 sets every directive here, so the attribute, which never overwrites a directive
     * the response already has, covers only the thrown 404.
     */
    private function moved(string $url): RedirectResponse
    {
        $response = $this->redirect($url, Response::HTTP_MOVED_PERMANENTLY);
        $response->setCache(PublicCache::page());

        return $response;
    }
}
