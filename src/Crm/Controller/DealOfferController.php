<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Crm\DealOfferForm;
use App\Crm\Extension\DealOfferPanel;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('ROLE_EDITOR')]
final class DealOfferController extends AbstractController
{
    #[Route('/admin/crm/deals/{id}/angebot', name: 'admin_crm_deals_offer', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
    public function __invoke(string $id, Request $request, DealOfferForm $offers): Response
    {
        $form = $offers->form($id);
        $form->handleRequest($request);

        return $this->refused($id, $form);
    }

    /**
     * The deal's page with the dialog open (S36). A forward, because only `DealRecordController::show()` builds the page.
     *
     * @param FormInterface<mixed> $form
     */
    private function refused(string $id, FormInterface $form): Response
    {
        $response = $this->forward(DealRecordController::class.'::show', [
            'id' => $id,
            '_route' => 'admin_crm_deals_show',
            DealOfferPanel::FORM_ATTRIBUTE => $form,
        ]);

        return $response->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
