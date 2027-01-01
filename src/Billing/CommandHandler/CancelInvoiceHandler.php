<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\CancelInvoice;
use App\Billing\Exception\InvoiceHasPayments;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Port\BillingSystem;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\InvoiceState;
use App\Billing\ValueObject\InvoiceStatus;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

/**
 * Reads the invoice first: a payment may have arrived since the last refresh, and an earlier try may have cancelled it.
 */
final class CancelInvoiceHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
        private readonly BillingSystem $billing,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(CancelInvoice $command): void
    {
        $invoice = $this->invoices->lock($command->invoiceId);
        if (InvoiceStatus::Open !== $invoice->state()) {
            throw InvoiceNotInState::is($invoice->state());
        }

        $answer = $this->billing->invoice($invoice->issuedReference());
        if (InvoiceState::Cancelled !== $answer->state) {
            if ($answer->paidRappen > 0 || \in_array($answer->state, [InvoiceState::PartlyPaid, InvoiceState::Paid], true)) {
                throw InvoiceHasPayments::create();
            }
            $answer = $this->billing->cancel($answer->reference);
        }

        $invoice->refreshed($answer, null, $this->clock->now());
    }
}
