<?php

declare(strict_types=1);

namespace App\Cms\Controller;

use App\Cms\Command\DeleteExpertReport;
use App\Cms\Exception\ExpertReportNotFound;
use App\Cms\ReadModel\ExpertReportEditorQuery;
use App\Cms\ValueObject\CmsFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Deletes an Erfahrungsbericht (#22) from its editor. The token `delete-expert-report-<id>` is checked here, not
 * with `#[IsCsrfTokenValid]`, which would send a logged-in editor to the login page (#25): a
 * bad token flashes `flash.action_failed` and goes back to the editor, nothing deleted.
 */
#[IsGranted('ROLE_EDITOR')]
final class ExpertReportDeleteController extends AbstractController
{
    public function __construct(
        private readonly ExpertReportEditorQuery $reports,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('/admin/profi-empfehlungen/{id}/loeschen', name: 'admin_expert_reports_delete', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(string $id, Request $request): Response
    {
        $report = $this->reports->byId($id) ?? throw $this->createNotFoundException();
        if (!$this->isCsrfTokenValid('delete-expert-report-'.$report->id, $request->getPayload()->getString('_token'))) {
            $this->addFlash('error', 'flash.action_failed');

            return $this->redirectToRoute('admin_expert_reports_edit', ['id' => $report->id], Response::HTTP_SEE_OTHER);
        }

        try {
            $this->commandBus->dispatch(new DeleteExpertReport($report->id, $report->slug));
        } catch (HandlerFailedException $failure) {
            if ([] !== $failure->getWrappedExceptions(ExpertReportNotFound::class)) {
                throw $this->createNotFoundException();
            }
            throw $failure;
        }

        $this->addFlash('success', CmsFlash::message('expert_reports.flash.deleted', ['name' => $report->h1]));

        return $this->redirectToRoute('admin_expert_reports', status: Response::HTTP_SEE_OTHER);
    }
}
