<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Portal\Form\PartnerSubmissionFormFactory;
use App\Shared\Http\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/backlink` (#84, R-50): the badge for download and the partner form. Cached like every public page: no session,
 * no query read, the same HTML for every visitor. On the signed `?gesendet=1` the page shows the thanks and the embed
 * codes in place of the form (`backlink_sent()`); that URL is cached as its own page.
 */
final class BacklinkController extends AbstractController
{
    public function __construct(
        private readonly PartnerSubmissionFormFactory $forms,
    ) {
    }

    #[Route(path: ['de' => '/backlink'], name: 'portal_backlink', methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::PAGE_TTL, staleWhileRevalidate: PublicCache::STALE_TTL, staleIfError: PublicCache::STALE_TTL)]
    public function __invoke(): Response
    {
        return $this->render('site/backlink/index.html.twig', [
            'partner_form' => $this->forms->create()->createView(),
        ]);
    }
}
