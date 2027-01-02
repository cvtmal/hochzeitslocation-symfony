<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Step 1 of 3 of a transfer, before BeginTransfer: the Location gets its customer in the billing system. Only a new one
 * takes name and address from the invoice; an existing one is never changed, because it may be a person's private entry.
 */
final readonly class PrepareCustomer implements AuditableCommand
{
    /**
     * @param string|null $chosenReference the customer that somebody picked; null keeps the linked one
     * @param bool        $createNew       without a pick: create a customer
     * @param string|null $linkedReference the linked customer that the page showed, null for none
     */
    public function __construct(
        public string $invoiceId,
        public ?string $chosenReference,
        public bool $createNew,
        public ?string $linkedReference,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('invoice', $this->invoiceId);
    }

    public function auditSummary(): array
    {
        return ['action' => 'customer_linked'];
    }
}
