<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Admin\Security\AdminIdentity;
use App\Crm\DealStart;
use App\Crm\ReadModel\CompanyRecordQuery;
use App\Crm\ReadModel\DealCardQuery;
use App\Crm\ReadModel\OwnerOptionsQuery;
use App\Crm\ValueObject\CrmFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The Deals tab of a company (C:2099): the record's left card, and all its deals where the timeline is. The dialog
 * "Deal starten" of both pages of a Location posts here; a refusal shows this tab with the dialog open.
 */
#[IsGranted('ROLE_EDITOR')]
final class CompanyDealsController extends AbstractController
{
    #[Route('/admin/crm/locations/{id}/deals', name: 'admin_crm_companies_deals', requirements: ['id' => Requirement::UUID], methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(string $id, CompanyRecordQuery $companies, OwnerOptionsQuery $owners, DealCardQuery $deals, DealStart $start, Request $request, #[CurrentUser] AdminIdentity $user): Response
    {
        $company = $companies->find($id) ?? throw $this->createNotFoundException();
        $form = $start->form($this->generateUrl('admin_crm_companies_deals', ['id' => $id]), $id);
        $dealId = $start->handle($form, $request, $user->id());
        if (null !== $dealId) {
            $this->addFlash('success', CrmFlash::message('deal.start.flash'));

            return $this->redirectToRoute('admin_crm_deals_show', ['id' => $dealId], status: Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/crm/company/deals.html.twig', [
            'company' => $company,
            'owners' => OwnerOptionsQuery::selectable($owners->all(), $company->ownerId),
            'deals' => $deals->allOfCompany($id),
            'start_form' => $start->view($form),
        ], new Response(status: $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
