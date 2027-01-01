<?php

declare(strict_types=1);

namespace App\Billing\Controller;

use App\Admin\Form\ConfirmActionType;
use App\Billing\BillingFailure;
use App\Billing\Command\CancelInvoice;
use App\Billing\Command\DeleteInvoice;
use App\Billing\Command\RefreshInvoices;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Port\BillingSystem;
use App\Billing\ReadModel\InvoiceRecordQuery;
use App\Billing\ValueObject\BillingFlash;
use App\Billing\ValueObject\InvoiceStatus;
use App\Shared\Exception\DomainException;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * One invoice (S35): the page, its one-button actions and the PDF. What its state does not allow has no button, and the
 * handler refuses it once more, because a colleague may have been faster.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/rechnungen/{id}', requirements: ['id' => Requirement::UUID], options: [LocalizedRoutes::UNLOCALIZED => true])]
final class InvoiceRecordController extends AbstractController
{
    public function __construct(
        private readonly InvoiceRecordQuery $invoices,
        private readonly BillingSystem $billing,
        private readonly FormFactoryInterface $forms,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    #[Route('', name: 'admin_billing_invoices_show', methods: ['GET'])]
    public function show(string $id): Response
    {
        $invoice = $this->invoices->find($id) ?? throw $this->createNotFoundException();
        $status = $invoice->status;

        return $this->render('admin/billing/invoice/show.html.twig', [
            'invoice' => $invoice,
            'delete_form' => $status->isEditable() ? $this->actionForm('delete', $id)->createView() : null,
            'cancel_form' => InvoiceStatus::Open === $status ? $this->actionForm('cancel', $id)->createView() : null,
            'refresh_form' => $status->isIssued() ? $this->actionForm('refresh', $id)->createView() : null,
        ]);
    }

    #[Route('/loeschen', name: 'admin_billing_invoices_delete', methods: ['POST'])]
    public function delete(string $id, Request $request): Response
    {
        $invoice = $this->invoices->find($id) ?? throw $this->createNotFoundException();
        if (!$this->run('delete', $id, $request, new DeleteInvoice($id))) {
            return $this->toRecord($id);
        }
        $this->addFlash('success', BillingFlash::message('invoice.record.flash.deleted', ['title' => $invoice->title]));

        return $this->redirectToRoute('admin_billing_invoices', status: Response::HTTP_SEE_OTHER);
    }

    #[Route('/stornieren', name: 'admin_billing_invoices_cancel', methods: ['POST'])]
    public function cancel(string $id, Request $request): Response
    {
        if ($this->run('cancel', $id, $request, new CancelInvoice($id))) {
            $this->addFlash('success', BillingFlash::message('invoice.record.flash.cancelled'));
        }

        return $this->toRecord($id);
    }

    #[Route('/abrufen', name: 'admin_billing_invoices_refresh', methods: ['POST'])]
    public function refresh(string $id, Request $request): Response
    {
        if ($this->run('refresh', $id, $request, new RefreshInvoices($id))) {
            $this->addFlash('success', BillingFlash::message('invoice.record.flash.refreshed'));
        }

        return $this->toRecord($id);
    }

    /**
     * A read, so it goes to the port without a command.
     */
    #[Route('/pdf', name: 'admin_billing_invoices_pdf', methods: ['GET'])]
    public function pdf(string $id): Response
    {
        $invoice = $this->invoices->find($id) ?? throw $this->createNotFoundException();

        try {
            $pdf = $this->billing->pdf($invoice->reference ?? throw InvoiceNotInState::is($invoice->status));
        } catch (DomainException $failure) {
            $this->addFlash('error', BillingFailure::message($failure) ?? throw $failure);

            return $this->toRecord($id);
        }

        // makeDisposition() throws on what is not ASCII, and the number is the other system's.
        $name = 'Rechnung-'.preg_replace('/[^A-Za-z0-9-]+/', '-', (string) $invoice->number).'.pdf';

        return new Response($pdf, headers: [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $name),
        ]);
    }

    /**
     * True when the command went through; otherwise a flash says why not.
     */
    private function run(string $action, string $id, Request $request, object $command): bool
    {
        $form = $this->actionForm($action, $id);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            $this->addFlash('error', BillingFlash::message('invoice.flash.action_failed'));

            return false;
        }

        try {
            $this->commandBus->dispatch($command);
        } catch (HandlerFailedException $failure) {
            if ([] !== $failure->getWrappedExceptions(InvoiceNotFound::class)) {
                throw $this->createNotFoundException();
            }
            $this->addFlash('error', BillingFailure::message($failure) ?? throw $failure);

            return false;
        }

        return true;
    }

    private function toRecord(string $id): Response
    {
        return $this->redirectToRoute('admin_billing_invoices_show', ['id' => $id], status: Response::HTTP_SEE_OTHER);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function actionForm(string $action, string $id): FormInterface
    {
        return $this->forms->createNamed($action.'_invoice', ConfirmActionType::class, null, [
            'action' => $this->generateUrl('admin_billing_invoices_'.$action, ['id' => $id]),
        ]);
    }
}
