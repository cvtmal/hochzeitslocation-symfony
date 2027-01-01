<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Admin\Security\AdminIdentity;
use App\Crm\ReadModel\RenewalListRow;
use App\Crm\ReadModel\RenewalNoticeDraftQuery;
use App\Crm\ReadModel\RenewalsQuery;
use App\Crm\RenewalNoticeForm;
use App\Crm\ValueObject\CrmFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * «Verlängerungen» (S41): the contracts that end within `RenewalWindow`, for every back-office user. `?deal=` names the
 * row whose dialog «Hinweis senden» is open, and the dialog posts to the same address; `?kuendigung=` names the one whose
 * dialog «Kündigung erfassen» is open, which posts to `ContractCancellationController`. A cancelled row opens neither.
 * One statement, two with the notice's dialog.
 */
#[IsGranted('ROLE_EDITOR')]
final class RenewalsController extends AbstractController
{
    #[Route('/admin/crm/deals/verlaengerungen', name: 'admin_crm_deals_renewals', methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(Request $request, RenewalsQuery $renewals, RenewalNoticeDraftQuery $drafts, RenewalNoticeForm $forms, #[CurrentUser] AdminIdentity $user): Response
    {
        $rows = $renewals->all();
        $query = $request->query->all();
        $picked = self::running($rows, $query['deal'] ?? null);
        $draft = null !== $picked && $picked->hasRecipient ? $drafts->forDeal($picked->dealId) : null;
        $form = null === $draft ? null : $forms->form($draft, $this->generateUrl('admin_crm_deals_renewals', ['deal' => $draft->dealId]));

        if ($request->isMethod('POST')) {
            $flash = match (true) {
                null === $picked => ['error', 'renewal.flash.gone'],
                null === $form => ['error', 'renewal.flash.contact_gone'],
                default => $forms->send($form, $request, $picked->dealId, $user->id()),
            };
            if (null !== $flash) {
                $this->addFlash($flash[0], CrmFlash::message($flash[1]));

                return $this->redirectToRoute('admin_crm_deals_renewals', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/crm/deal/renewals.html.twig', [
            'renewals' => $rows,
            'notice_form' => $form?->createView(),
            'cancelling' => $request->isMethod('GET') ? self::running($rows, $query['kuendigung'] ?? null) : null,
        ], new Response(status: $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }

    /**
     * @param list<RenewalListRow> $rows
     */
    private static function running(array $rows, mixed $dealId): ?RenewalListRow
    {
        return array_find($rows, static fn (RenewalListRow $row): bool => $row->dealId === $dealId && null === $row->cancelledAt && $row->renews);
    }
}
