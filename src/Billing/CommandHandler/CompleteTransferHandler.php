<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\CompleteTransfer;
use App\Billing\Entity\BillingInvoice;
use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\CustomerNotChosen;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Exception\InvoiceTotalDiffers;
use App\Billing\Port\BillingSystem;
use App\Billing\Repository\BillingCustomerRepository;
use App\Billing\Repository\BillingInvoiceLineRepository;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\InvoiceDraft;
use App\Billing\ValueObject\InvoiceLine;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceState;
use App\Billing\ValueObject\InvoiceStatus;
use App\Shared\Exception\DomainException;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

/**
 * A refusal is returned, not thrown: `command.bus` rolls back on every exception, and the invoice must become a draft
 * again. `BillingUnavailable` is never caught, so the state stays `transferring`.
 */
final class CompleteTransferHandler implements CommandHandlerInterface
{
    /** One rounding step. A larger difference means a wrong VAT rate or account over there. */
    private const int TOLERANCE_RAPPEN = 5;

    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
        private readonly BillingInvoiceLineRepository $lines,
        private readonly BillingCustomerRepository $customers,
        private readonly BillingSystem $billing,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(CompleteTransfer $command): ?DomainException
    {
        $invoice = $this->invoices->lock($command->invoiceId);
        if (InvoiceStatus::Transferring !== $invoice->state()) {
            throw InvoiceNotInState::is($invoice->state());
        }

        $request = $this->request($invoice);
        $draft = null;
        try {
            // May be the invoice of an earlier try, in any state. One that is no draft any more was issued then.
            $answer = $this->billing->createDraft($request);
            if (InvoiceState::Draft === $answer->state) {
                $draft = $answer;
                $ourRappen = $invoice->totals()->totalRappen;
                if (abs($draft->totalRappen - $ourRappen) > self::TOLERANCE_RAPPEN) {
                    throw InvoiceTotalDiffers::between($ourRappen, $draft->totalRappen);
                }
                $answer = $this->billing->issue($draft->reference);
            }
        } catch (BillingNotConfigured|BillingRequestRefused|InvoiceTotalDiffers $refusal) {
            // If this fails too, its exception leaves the state `transferring`. It also refuses an invoice that was
            // issued after all.
            if (null !== $draft) {
                $this->billing->deleteDraft($draft->reference);
            }
            $invoice->backToDraft($this->clock->now());

            return $refusal;
        }

        // Outside the try: the invoice is issued, so a refusal from here on must not make it a draft again.
        $lastPaidOn = $answer->paidRappen > 0 ? $this->billing->lastPaymentOn($answer->reference) : null;
        $invoice->issued($answer, $lastPaidOn, $this->clock->now());

        return null;
    }

    private function request(BillingInvoice $invoice): InvoiceDraft
    {
        $customer = $this->customers->find($invoice->companyId()) ?? throw CustomerNotChosen::create();

        return new InvoiceDraft(
            $customer->reference(),
            $invoice->customer(),
            $invoice->id(),
            $invoice->title(),
            array_map(
                static fn (InvoiceLineInput $line): InvoiceLine => new InvoiceLine($line->text, $line->quantity, $line->unitPriceRappen),
                $this->lines->ofInvoice($invoice),
            ),
            $invoice->issuedOn(),
            $invoice->dueOn(),
        );
    }
}
