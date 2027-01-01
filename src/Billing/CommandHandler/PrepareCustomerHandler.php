<?php

declare(strict_types=1);

namespace App\Billing\CommandHandler;

use App\Billing\Command\PrepareCustomer;
use App\Billing\Entity\BillingCustomer;
use App\Billing\Exception\CustomerNotChosen;
use App\Billing\Port\BillingSystem;
use App\Billing\Repository\BillingCustomerRepository;
use App\Billing\Repository\BillingInvoiceRepository;
use App\Billing\ValueObject\InvoiceStatus;
use App\Shared\Messenger\CommandHandlerInterface;
use Psr\Clock\ClockInterface;

/**
 * A link that the page did not show wins over the choice made there: it comes from a double click or a colleague, and
 * following the choice would create a second customer.
 */
final class PrepareCustomerHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly BillingInvoiceRepository $invoices,
        private readonly BillingCustomerRepository $customers,
        private readonly BillingSystem $billing,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(PrepareCustomer $command): void
    {
        $invoice = $this->invoices->lock($command->invoiceId);
        $invoice->assertTransferable();

        $customer = $this->customers->find($invoice->companyId());
        // Linked by somebody faster than this page, or by an earlier try whose draft may exist over there for that customer.
        $keepLinked = null !== $customer
            && ($customer->reference() !== $command->linkedReference || InvoiceStatus::Transferring === $invoice->state());

        if (!$keepLinked && null === $command->chosenReference && $command->createNew) {
            $reference = $this->billing->createCustomer($invoice->customer())->reference;
        } else {
            $reference = ($keepLinked ? null : $command->chosenReference)
                ?? $customer?->reference()
                ?? throw CustomerNotChosen::create();
            $this->billing->updateCustomer($reference, $invoice->customer());
        }

        $now = $this->clock->now();
        if (null === $customer) {
            $this->customers->add(new BillingCustomer($invoice->companyId(), $reference, $now));
        } else {
            $customer->link($reference, $now);
        }
    }
}
