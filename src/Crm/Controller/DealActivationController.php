<?php

declare(strict_types=1);

namespace App\Crm\Controller;

use App\Crm\DealActivationForm;
use App\Crm\Extension\DealActivationPanel;
use App\Crm\ReadModel\DealActivation;
use App\Crm\ReadModel\DealActivationQuery;
use App\Crm\ValueObject\CrmFlash;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * The two dialogs of the panel «Aktivierung» (S39), for every back-office user.
 */
#[IsGranted('ROLE_EDITOR')]
#[Route('/admin/crm/deals/{id}', requirements: ['id' => Requirement::UUID], methods: ['POST'], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class DealActivationController extends AbstractController
{
    public function __construct(
        private readonly DealActivationQuery $activations,
        private readonly DealActivationForm $forms,
        private readonly HttpKernelInterface $kernel,
    ) {
    }

    #[Route('/aktivieren', name: 'admin_crm_deals_activate')]
    public function activate(string $id, Request $request): Response
    {
        $deal = $this->deal($id);
        if (!$deal->waiting) {
            return $this->back($id, ['error', 'deal.activation.flash.gone']);
        }

        $form = $this->forms->activation($deal, $this->generateUrl('admin_crm_deals_activate', ['id' => $id]));
        $flash = $this->forms->activate($form, $request, $id);

        return null === $flash ? $this->refused($request, $id, $form) : $this->back($id, $flash);
    }

    #[Route('/laufzeit', name: 'admin_crm_deals_term')]
    public function term(string $id, Request $request): Response
    {
        $form = $this->forms->term($this->deal($id), $this->generateUrl('admin_crm_deals_term', ['id' => $id]));
        $flash = $this->forms->changeTerm($form, $request, $id);

        return null === $flash ? $this->refused($request, $id, $form) : $this->back($id, $flash);
    }

    private function deal(string $id): DealActivation
    {
        return $this->activations->ofDeal($id) ?? throw $this->createNotFoundException();
    }

    /**
     * @param array{string, string} $flash
     */
    private function back(string $id, array $flash): Response
    {
        $this->addFlash($flash[0], CrmFlash::message($flash[1]));

        return $this->redirectToRoute('admin_crm_deals_show', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    /**
     * The deal's page with the dialog open, as `DealOfferController::refused()` does it: a GET sub-request without the
     * posted fields, because `show()` takes every POST as its own form «Gewonnen».
     *
     * @param FormInterface<mixed> $form
     */
    private function refused(Request $request, string $id, FormInterface $form): Response
    {
        $page = $request->duplicate([], [], [
            '_controller' => DealRecordController::class.'::show',
            'id' => $id,
            '_route' => 'admin_crm_deals_show',
            DealActivationPanel::FORM_ATTRIBUTE => $form,
        ], files: []);
        $page->setMethod(Request::METHOD_GET);

        return $this->kernel->handle($page, HttpKernelInterface::SUB_REQUEST)->setStatusCode(Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
