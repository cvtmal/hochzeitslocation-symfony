<?php

declare(strict_types=1);

namespace App\Portal\Controller;

use App\Portal\Command\ApprovePartnerSubmission;
use App\Portal\Command\RejectPartnerSubmission;
use App\Portal\ReadModel\PartnerSubmissionQueue;
use App\Portal\ValueObject\PartnerStatus;
use App\Portal\ValueObject\PortalFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Staff decide on partner submissions from /backlink (#84, R-51). A decision reads the status first, so a double
 * click or a stale page sends no command and leaves no audit row. After a decision staff land on the tab they came
 * from.
 */
#[IsGranted('ROLE_EDITOR')]
final class PartnerReviewController extends AbstractController
{
    private const string TOKEN = 'submit';

    public function __construct(
        private readonly MessageBusInterface $commandBus,
        private readonly PartnerSubmissionQueue $queue,
    ) {
    }

    #[Route('/admin/partner', name: 'admin_portal_partners', methods: ['GET'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function index(Request $request): Response
    {
        $value = $request->query->all()['status'] ?? null;
        $status = (\is_string($value) ? PartnerStatus::tryFrom($value) : null) ?? PartnerStatus::Submitted;

        $counts = [];
        foreach (PartnerStatus::cases() as $case) {
            $counts[$case->value] = $this->queue->count($case);
        }
        $total = $counts[$status->value];
        $lastPage = max(1, (int) ceil($total / PartnerSubmissionQueue::PER_PAGE));
        $page = min(self::page($request), $lastPage);

        return $this->render('admin/portal/partners/index.html.twig', [
            'status' => $status,
            'statuses' => PartnerStatus::cases(),
            'counts' => $counts,
            'rows' => $total > 0 ? $this->queue->byStatus($status, $page) : [],
            'page' => $page,
            'last_page' => $lastPage,
            'total' => $total,
            'per_page' => PartnerSubmissionQueue::PER_PAGE,
        ]);
    }

    #[Route('/admin/partner/{id}/freigeben', name: 'admin_portal_partner_approve', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function approve(string $id, Request $request): Response
    {
        return $this->decide($id, $request, PartnerStatus::Approved, new ApprovePartnerSubmission($id), 'admin.partners.flash.approved');
    }

    #[Route('/admin/partner/{id}/ablehnen', name: 'admin_portal_partner_reject', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function reject(string $id, Request $request): Response
    {
        return $this->decide($id, $request, PartnerStatus::Rejected, new RejectPartnerSubmission($id), 'admin.partners.flash.rejected');
    }

    private function decide(string $id, Request $request, PartnerStatus $target, object $command, string $successKey): Response
    {
        $current = $this->queue->status($id);
        if (!$this->hasValidToken($request)) {
            return $this->back('error', 'admin.partners.flash.action_failed', $current);
        }
        if (null === $current || $target === $current) {
            return $this->back('error', 'admin.partners.flash.gone', $current);
        }

        $this->commandBus->dispatch($command);

        return $this->back('success', $successKey, $current);
    }

    private function hasValidToken(Request $request): bool
    {
        $token = $request->request->all()['_token'] ?? null;

        return \is_string($token) && $this->isCsrfTokenValid(self::TOKEN, $token);
    }

    /**
     * @param PartnerStatus|null $tab the status the row had, so staff stay on its tab
     */
    private function back(string $type, string $key, ?PartnerStatus $tab): Response
    {
        $this->addFlash($type, PortalFlash::message($key));
        $parameters = null === $tab || PartnerStatus::Submitted === $tab ? [] : ['status' => $tab->value];

        return $this->redirectToRoute('admin_portal_partners', $parameters, Response::HTTP_SEE_OTHER);
    }

    /**
     * `ListQueryString::page()`'s three lines, as in `AccountsController`: Portal may not depend on Crm.
     */
    private static function page(Request $request): int
    {
        $value = $request->query->all()['page'] ?? null;
        $page = \is_string($value) ? filter_var($value, \FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        return false === $page ? 1 : $page;
    }
}
