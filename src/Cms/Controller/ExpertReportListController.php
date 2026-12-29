<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\ReadModel\ExpertReportList;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The Erfahrungsberichte (#22), the last edited first, with their venue and status, a button for
 * a new one and links to the authors and the article images.
 */
#[IsGranted('ROLE_EDITOR')]
final class ExpertReportListController extends AbstractController
{
    public function __construct(
        private readonly ExpertReportList $reports,
    ) {
    }

    #[Route('/admin/profi-empfehlungen', name: 'admin_expert_reports', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(): Response
    {
        return $this->render('admin/cms/expert_reports/list.html.twig', ['rows' => $this->reports->all()]);
    }
}
