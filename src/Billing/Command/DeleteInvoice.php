<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Deletes an invoice that is still a draft, with its lines. The billing system does not know it yet.
 */
final readonly class DeleteInvoice implements AuditableCommand
{
    public function __construct(
        public string $invoiceId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('invoice', $this->invoiceId);
    }

    public function auditSummary(): array
    {
        return ['action' => 'deleted'];
    }
}
