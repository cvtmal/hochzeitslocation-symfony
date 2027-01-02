<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The guide for new sales people, in German and in Hungarian. Only the text changes its language: the request keeps the
 * locale `de`, and so does everything around the text.
 */
#[IsGranted('ROLE_EDITOR')]
final class DealGuideController extends AbstractController
{
    #[Route('/admin/crm/deals/anleitung', name: 'admin_crm_deals_guide', defaults: ['language' => 'de'], methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    #[Route('/admin/crm/deals/anleitung/hu', name: 'admin_crm_deals_guide_hu', defaults: ['language' => 'hu'], methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(string $language): Response
    {
        return $this->render('admin/crm/deal/guide.html.twig', ['language' => $language]);
    }
}
