<?php

declare(strict_types=1);

namespace App\Contributions\Controller;

use App\Contributions\ReadModel\InvitationListQuery;
use App\Shared\Translation\LocalizedRoutes;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The one list of the Location-Empfehlungen (#92): every invitation to one and every Erfahrungsbericht, each with its
 * stage and next step. Why it stands here: `GuideOverviewController`.
 */
#[IsGranted('ROLE_EDITOR')]
final class ExpertReportOverviewController extends AbstractController
{
    #[Route('/admin/profi-empfehlungen', name: 'admin_expert_reports', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(Request $request, InvitationListQuery $list, ClockInterface $clock): Response
    {
        return $this->render('admin/contributions/expert_report/index.html.twig', [
            'list' => $list->expertReports(self::page($request), $clock->now()),
        ]);
    }

    /**
     * As `AccountsController::page()`. A page outside the range is clamped by the query.
     */
    private static function page(Request $request): int
    {
        $value = $request->query->all()['page'] ?? null;
        $page = \is_string($value) ? filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return false === $page ? 1 : $page;
    }
}
