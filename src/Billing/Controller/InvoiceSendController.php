<?php

declare(strict_types=1);

namespace App\Billing\Controller;

use App\Billing\BillingFailure;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Form\SendInvoiceData;
use App\Billing\Form\SendInvoiceType;
use App\Billing\ReadModel\InvoiceRecord;
use App\Billing\ReadModel\InvoiceRecordQuery;
use App\Billing\ValueObject\BillingFlash;
use App\Shared\Translation\LocalizedRoutes;
use App\Shared\Twig\SwissFormatExtension;
use App\Shared\ValueObject\Chf;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * «Senden» (S35): the mail with an issued invoice. The billing system adds the PDF and its link.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/rechnungen/{id}/senden', name: 'admin_billing_invoices_send', requirements: ['id' => Requirement::UUID], options: [LocalizedRoutes::UNLOCALIZED => true], methods: ['GET', 'POST'])]
final class InvoiceSendController extends AbstractController
{
    public function __construct(
        private readonly InvoiceRecordQuery $invoices,
        private readonly SwissFormatExtension $format,
        private readonly TranslatorInterface $translator,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(string $id, Request $request): Response
    {
        $invoice = $this->invoices->find($id) ?? throw $this->createNotFoundException();
        if (!$invoice->status->isSendable()) {
            $this->addFlash('error', BillingFailure::message(InvoiceNotInState::is($invoice->status)));

            return $this->toRecord($id);
        }

        $data = $this->defaults($invoice);
        $form = $this->createForm(SendInvoiceType::class, $data);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $this->commandBus->dispatch($data->toCommand($id));
                $this->addFlash('success', BillingFlash::message('invoice.send.flash.sent', ['to' => $data->to]));

                return $this->toRecord($id);
            } catch (HandlerFailedException $failure) {
                $message = BillingFailure::message($failure) ?? throw $failure;
                if ([] !== $failure->getWrappedExceptions(InvoiceNotFound::class)) {
                    throw $this->createNotFoundException();
                }
                // Away from the form: one more click there could send the mail twice.
                if ([] !== $failure->getWrappedExceptions(BillingUnavailable::class)) {
                    $this->addFlash('error', BillingFlash::message('invoice.send.flash.unknown'));

                    return $this->toRecord($id);
                }
                if ([] !== $failure->getWrappedExceptions(InvoiceNotInState::class)) {
                    $this->addFlash('error', $message);

                    return $this->toRecord($id);
                }
                // Nothing went out, so the typed text stays.
                $form->addError(new FormError($message->trans($this->translator)));
            }
        }

        return $this->render('admin/billing/invoice/send.html.twig', ['invoice' => $invoice, 'form' => $form]);
    }

    private function defaults(InvoiceRecord $invoice): SendInvoiceData
    {
        $parameters = [
            'number' => (string) $invoice->number,
            'total' => Chf::display($invoice->totals->totalRappen),
            'due_on' => $this->format->date($invoice->dueOn),
        ];

        $data = new SendInvoiceData();
        $data->to = $invoice->customer->email;
        $data->subject = $this->translator->trans('invoice.send.default.subject', $parameters, 'billing');
        $data->text = $this->translator->trans('invoice.send.default.text', $parameters, 'billing');

        return $data;
    }

    private function toRecord(string $id): Response
    {
        return $this->redirectToRoute('admin_billing_invoices_show', ['id' => $id], status: Response::HTTP_SEE_OTHER);
    }
}
