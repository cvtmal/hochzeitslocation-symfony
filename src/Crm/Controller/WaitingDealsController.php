<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Crm\DealActivationForm;
use App\Crm\ReadModel\DealActivation;
use App\Crm\ReadModel\DealActivationQuery;
use App\Crm\ValueObject\CrmFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * «Gewonnen, noch nicht aktiviert» (S39): the won deals that wait, for every back-office user. `?deal=` names the row
 * whose dialog is open, and the dialog posts to the same address. One statement.
 */
#[IsGranted('ROLE_EDITOR')]
final class WaitingDealsController extends AbstractController
{
    #[Route('/admin/crm/deals/aktivierung', name: 'admin_crm_deals_waiting', methods: ['GET', 'POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(Request $request, DealActivationQuery $activations, DealActivationForm $forms): Response
    {
        $deals = $activations->waiting();
        $id = $request->query->all()['deal'] ?? null;
        $picked = array_find($deals, static fn (DealActivation $deal): bool => $deal->dealId === $id);
        $form = null === $picked ? null : $forms->activation($picked, $this->generateUrl('admin_crm_deals_waiting', ['deal' => $picked->dealId]));

        if ($request->isMethod('POST')) {
            $flash = null === $picked || null === $form ? ['error', 'deal.activation.flash.gone'] : $forms->activate($form, $request, $picked->dealId);
            if (null !== $flash) {
                $this->addFlash($flash[0], CrmFlash::message($flash[1]));

                return $this->redirectToRoute('admin_crm_deals_waiting', status: Response::HTTP_SEE_OTHER);
            }
        }

        return $this->render('admin/crm/deal/waiting.html.twig', [
            'deals' => $deals,
            'picked' => $picked,
            'activate_form' => null === $form ? null : $forms->view($form),
        ], new Response(status: $request->isMethod('POST') ? Response::HTTP_UNPROCESSABLE_ENTITY : Response::HTTP_OK));
    }
}
