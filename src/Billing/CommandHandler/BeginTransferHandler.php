<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\BeginTransfer;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\InvoiceStatus;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class BeginTransferHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(BeginTransfer $command): void
    {
        $invoice = $this->invoices->lock($command->invoiceId);

        // A repeat after an unknown outcome.
        if (InvoiceStatus::Transferring === $invoice->state()) {
            return;
        }

        $invoice->beginTransfer($this->clock->now());
    }
}
