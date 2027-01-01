<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\RefreshInvoices;
use App\Billing\Entity\BillingInvoice;
use App\Billing\Port\BillingSystem;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\Invoice;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

/**
 * A single invoice that the billing system does not find is a BillingRequestRefused, as the port throws it. Among all,
 * it must not stop the others, so its number is returned.
 */
final class RefreshInvoicesHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
        private readonly BillingSystem $billing,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * @return list<string>
     */
    public function __invoke(RefreshInvoices $command): array
    {
        if (null === $command->invoiceId) {
            return $this->refreshOpen();
        }

        $invoice = $this->invoices->lock($command->invoiceId);
        $this->takeOver($invoice, $this->billing->invoice($invoice->issuedReference()));

        return [];
    }

    /**
     * @return list<string>
     */
    private function refreshOpen(): array
    {
        $open = $this->invoices->lockOpen();
        if ([] === $open) {
            return [];
        }

        $references = array_map(static fn (BillingInvoice $invoice): string => $invoice->issuedReference(), $open);
        $answers = array_column($this->billing->invoices($references), null, 'reference');

        $unknown = [];
        foreach ($open as $invoice) {
            $answer = $answers[$invoice->issuedReference()] ?? null;
            if (null === $answer) {
                $unknown[] = (string) $invoice->number();
                continue;
            }
            $this->takeOver($invoice, $answer);
        }

        return $unknown;
    }

    private function takeOver(BillingInvoice $invoice, Invoice $answer): void
    {
        // One more request per invoice, so only when there is a new day to learn.
        $lastPaidOn = match (true) {
            $answer->paidRappen <= 0 => null,
            $answer->paidRappen !== $invoice->paidRappen() => $this->billing->lastPaymentOn($answer->reference),
            default => $invoice->lastPaidOn(),
        };

        $invoice->refreshed($answer, $lastPaidOn, $this->clock->now());
    }
}
