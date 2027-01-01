<?php

declare(strict_types=1);

namespace App\Billing\Controller;

use App\Billing\BillingFailure;
use App\Billing\Command\BeginTransfer;
use App\Billing\Command\CompleteTransfer;
use App\Billing\Command\PrepareCustomer;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Exception\CustomerNotChosen;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Form\TransferData;
use App\Billing\Form\TransferType;
use App\Billing\Port\BillingSystem;
use App\Billing\ReadModel\InvoiceRecord;
use App\Billing\ReadModel\InvoiceRecordQuery;
use App\Billing\ValueObject\BillingFlash;
use App\Billing\ValueObject\Customer;
use App\Shared\Exception\DomainException;
use App\Shared\Translation\LocalizedRoutes;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * «Übertragen» (S35): chooses the customer in the billing system, then sends the three commands of a transfer one after
 * the other. Each commits for itself, so a failure leaves a state from which the transfer can be repeated.
 */
#[IsGranted('ROLE_ADMIN')]
#[Route('/admin/rechnungen/{id}/uebertragen', name: 'admin_billing_invoices_transfer', requirements: ['id' => Requirement::UUID], options: [LocalizedRoutes::UNLOCALIZED => true], methods: ['GET', 'POST'])]
final class InvoiceTransferController extends AbstractController
{
    private const int TERM_MAX = 200;

    public function __construct(
        private readonly InvoiceRecordQuery $invoices,
        private readonly BillingSystem $billing,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(string $id, Request $request): Response
    {
        $invoice = $this->invoices->find($id) ?? throw $this->createNotFoundException();
        if (!$invoice->status->isTransferable()) {
            $this->flashFailure(InvoiceNotInState::is($invoice->status));

            return $this->toRecord($id);
        }

        // While `transferring` the handler keeps the linked customer, so another one is not offered.
        $chooseOther = $invoice->status->isEditable() && null !== $invoice->customerReference && 'neu' === self::query($request, 'kunde');
        $choosing = null === $invoice->customerReference || $chooseOther;
        $page = ['id' => $id] + ($chooseOther ? ['kunde' => 'neu'] : []);

        $term = self::term($request) ?? $invoice->customer->name;
        $hits = null;
        $form = null;
        $searchError = null;
        try {
            $hits = $choosing ? $this->search($invoice->customer->email, $term) : null;
        } catch (DomainException $failure) {
            $searchError = BillingFailure::message($failure, $invoice->status->isEditable()) ?? throw $failure;
        }

        // Without the hits a choice cannot be checked, so a POST ends here as well, with nothing sent.
        if (null === $searchError) {
            $data = new TransferData();
            $data->linked = $invoice->customerReference;
            $data->customer = [] === $hits ? TransferData::NEW_CUSTOMER : null;
            $form = $this->createForm(TransferType::class, $data, [
                'action' => $this->generateUrl('admin_billing_invoices_transfer', $page + ($choosing ? ['q' => $term] : [])),
                'hits' => $hits,
            ]);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                return $this->transfer($invoice, $data->toCommand($id), $page);
            }
        }

        return $this->render('admin/billing/invoice/transfer.html.twig', [
            'invoice' => $invoice,
            'form' => $form,
            'search_error' => $searchError,
            'choosing' => $choosing,
            'choose_other' => $chooseOther,
            'term' => $term,
        ]);
    }

    /**
     * @param array<string, string> $page the address of this page, without the search term
     */
    private function transfer(InvoiceRecord $invoice, PrepareCustomer $prepare, array $page): Response
    {
        $isDraft = $invoice->status->isEditable();

        try {
            $this->commandBus->dispatch($prepare);
        } catch (HandlerFailedException $failure) {
            $unavailable = [] !== $failure->getWrappedExceptions(BillingUnavailable::class);
            if ($unavailable && $prepare->createNew) {
                $this->addFlash('error', BillingFlash::message('invoice.transfer.flash.customer_unknown'));
            } elseif ($isDraft && [] !== $failure->getWrappedExceptions(BillingRequestRefused::class)) {
                $this->addFlash('error', self::withAdvice('invoice.transfer.flash.customer_refused', $failure));
            } else {
                $this->flashFailure($failure, $isDraft);
            }

            // Without the term, this page searches for the name of the invoice, which a customer just created has.
            return $unavailable || [] !== $failure->getWrappedExceptions(CustomerNotChosen::class)
                ? $this->redirectToRoute('admin_billing_invoices_transfer', $page, Response::HTTP_SEE_OTHER)
                : $this->toRecord($invoice->id);
        }

        try {
            $this->commandBus->dispatch(new BeginTransfer($invoice->id));
            // A refusal is returned, and the invoice is a draft again. What is thrown leaves it `transferring`.
            $refusal = $this->commandBus->dispatch(new CompleteTransfer($invoice->id))->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            $this->flashFailure($failure);

            return $this->toRecord($invoice->id);
        }

        if ($refusal instanceof BillingRequestRefused) {
            $this->addFlash('error', self::withAdvice('invoice.transfer.flash.refused', $refusal));
        } elseif ($refusal instanceof DomainException) {
            $this->flashFailure($refusal, true);
        } else {
            $this->addFlash('success', BillingFlash::message('invoice.transfer.flash.done'));
        }

        return $this->toRecord($invoice->id);
    }

    /**
     * By the e-mail address and by the term, each customer once.
     *
     * @return list<Customer>
     */
    private function search(?string $email, string $term): array
    {
        $hits = [];
        foreach (array_unique([$email ?? $term, $term]) as $wanted) {
            foreach ($this->billing->searchCustomers($wanted) as $customer) {
                $hits[$customer->reference] ??= $customer;
            }
        }

        return array_values($hits);
    }

    private function flashFailure(\Throwable $failure, bool $staysDraft = false): void
    {
        if ($failure instanceof HandlerFailedException && [] !== $failure->getWrappedExceptions(InvoiceNotFound::class)) {
            throw $this->createNotFoundException();
        }

        $this->addFlash('error', BillingFailure::message($failure, $staysDraft) ?? throw $failure);
    }

    /**
     * What to do next, then what the other system said.
     */
    private static function withAdvice(string $key, \Throwable $failure): TranslatableMessage
    {
        return BillingFlash::message($key, ['reason' => BillingFailure::message($failure) ?? throw $failure]);
    }

    private function toRecord(string $id): Response
    {
        return $this->redirectToRoute('admin_billing_invoices_show', ['id' => $id], status: Response::HTTP_SEE_OTHER);
    }

    private static function term(Request $request): ?string
    {
        $term = self::query($request, 'q');
        if (!mb_check_encoding($term, 'UTF-8') || str_contains($term, "\0")) {
            return null;
        }
        $term = mb_substr(trim($term), 0, self::TERM_MAX);

        return '' === $term ? null : $term;
    }

    private static function query(Request $request, string $name): string
    {
        $value = $request->query->all()[$name] ?? null;

        return \is_string($value) ? $value : '';
    }
}
