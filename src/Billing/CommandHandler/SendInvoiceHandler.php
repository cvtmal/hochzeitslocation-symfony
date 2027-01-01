<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\SendInvoice;
use App\Billing\Port\BillingSystem;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\InvoiceMail;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

final class SendInvoiceHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
        private readonly BillingSystem $billing,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(SendInvoice $command): void
    {
        $invoice = $this->invoices->lock($command->invoiceId);
        $invoice->assertSendable();

        $this->billing->send($invoice->issuedReference(), new InvoiceMail($command->to, $command->subject, $command->text));
        $invoice->sent($command->to, $this->clock->now());
    }
}
