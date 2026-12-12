<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Shared\Http\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/fuer-locations` (#67): the packages and prices for location managers. Portal's one page outside `/konto`,
 * so it is localized and cached like every public page: no session, no query read, the same HTML for
 * every visitor. Every text is a catalogue key or a text block, so the page takes no variable.
 */
final class OfferController extends AbstractController
{
    #[Route(path: ['de' => '/fuer-locations'], name: 'portal_offer', methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::PAGE_TTL, staleWhileRevalidate: PublicCache::STALE_TTL, staleIfError: PublicCache::STALE_TTL)]
    public function __invoke(): Response
    {
        return $this->render('site/offer/show.html.twig');
    }
}
