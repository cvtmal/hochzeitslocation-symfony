<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Creates or rewrites an invoice that is still a draft (S35). The id comes from EntityId::generate() before dispatch
 * for a new one. Location and deal are fixed at creation: a change ignores them.
 */
final readonly class SaveInvoice implements AuditableCommand
{
    /**
     * @param list<InvoiceLineInput> $lines    1 to 20, in their order
     * @param string|null            $loadedAt `billing_invoices.updated_at` in Unix seconds when the invoice was read; null: a new invoice
     */
    public function __construct(
        public string $id,
        public string $companyId,
        public ?string $dealId,
        public CustomerDetails $customer,
        public string $title,
        public \DateTimeImmutable $issuedOn,
        public \DateTimeImmutable $dueOn,
        public array $lines,
        public ?string $loadedAt = null,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('invoice', $this->id);
    }

    public function auditSummary(): array
    {
        return ['action' => null === $this->loadedAt ? 'created' : 'changed'];
    }
}
