<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Portal\ReadModel\PartnerList;
use App\Shared\Http\PublicCache;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\Cache;
use Symfony\Component\Routing\Attribute\Route;

/**
 * `/partner` (#84, R-51): the approved partners, grouped by category. Cached like every public page, with no session;
 * an approval or the reject of an approved partner purges the store (ApprovePartnerSubmissionHandler).
 */
final class PartnerController extends AbstractController
{
    public function __construct(
        private readonly PartnerList $partners,
    ) {
    }

    #[Route(path: ['de' => '/partner'], name: 'portal_partners', methods: ['GET'])]
    #[Cache(public: true, smaxage: PublicCache::PAGE_TTL, staleWhileRevalidate: PublicCache::STALE_TTL, staleIfError: PublicCache::STALE_TTL)]
    public function __invoke(): Response
    {
        return $this->render('site/partner/index.html.twig', [
            'groups' => $this->partners->approvedByCategory(),
        ]);
    }
}
