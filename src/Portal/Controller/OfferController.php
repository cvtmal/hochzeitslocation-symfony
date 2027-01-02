<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Portal\ValueObject\PackagePrice;
use App\Portal\ValueObject\SignupSource;
use App\Shared\Http\PublicCache;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/fuer-locations` (#67): the packages and prices for location managers. Portal's one page outside `/konto`,
 * so it is localized and cached like every public page: no session, the same HTML for every visitor of a URL.
 * It reads `quelle` from the query and hands it on to the sign-up links (#131), and stores nothing.
 */
final class OfferController extends AbstractController
{
    #[Route(path: ['de' => '/fuer-locations'], name: 'portal_offer', methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::PAGE_TTL, staleWhileRevalidate: PublicCache::STALE_TTL, staleIfError: PublicCache::STALE_TTL)]
    public function __invoke(Request $request, ClockInterface $clock): Response
    {
        $response = $this->render('site/offer/show.html.twig', [
            'source' => SignupSource::fromQuery($request->query)->source,
        ]);

        // A copy made while the founding offer runs must not promise it after its last day.
        $now = $clock->now();
        if (PackagePrice::foundingIsOpen($now) && !PackagePrice::foundingIsOpen($now->modify('+1 day'))) {
            $response->setSharedMaxAge(PublicCache::secondsUntilMidnight($now));
        }

        return $response;
    }
}
