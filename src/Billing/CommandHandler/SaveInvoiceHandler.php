<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\SaveInvoice;
use App\Billing\Entity\BillingInvoice;
use App\Billing\Exception\InvalidInvoiceLines;
use App\Billing\Exception\StaleInvoice;
use App\Billing\Repository\BillingInvoiceLineRepository;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceTotals;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

/**
 * Every save moves `updated_at`, also when only the lines changed, because that is what the stale check compares.
 */
final class SaveInvoiceHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
        private readonly BillingInvoiceLineRepository $lines,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(SaveInvoice $command): void
    {
        $count = \count($command->lines);
        if ($count < 1 || $count > InvoiceLineInput::MAX_PER_INVOICE) {
            throw InvalidInvoiceLines::count($count);
        }

        $now = $this->clock->now();
        $totals = InvoiceTotals::of($command->lines);

        if (null === $command->loadedAt) {
            $invoice = new BillingInvoice(
                $command->id,
                $command->companyId,
                $command->dealId,
                $command->customer,
                $command->title,
                $command->issuedOn,
                $command->dueOn,
                $totals,
                $now,
            );
            $this->invoices->add($invoice);
        } else {
            $invoice = $this->invoices->lock($command->id);
            $invoice->assertEditable();
            if ($invoice->updatedAt()->format('U') !== $command->loadedAt) {
                throw StaleInvoice::create();
            }
            $invoice->rewrite($command->customer, $command->title, $command->issuedOn, $command->dueOn, $totals, $now);
        }

        $this->lines->replace($invoice, $command->lines);
    }
}
