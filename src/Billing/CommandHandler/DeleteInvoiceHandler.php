<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\DeleteInvoice;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Shared\Messenger\CommandHandlerInterface;

final class DeleteInvoiceHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
    ) {
    }

    public function __invoke(DeleteInvoice $command): void
    {
        $invoice = $this->invoices->lock($command->invoiceId);
        $invoice->assertEditable();

        $this->invoices->delete($invoice->id());
    }
}
