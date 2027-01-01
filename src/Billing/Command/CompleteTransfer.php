<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Step 3 of 3 of a transfer: creates and issues the invoice in the billing system. The handler returns null, or the
 * refusal that made the invoice a draft again. An exception means that the outcome is unknown: the invoice stays
 * `transferring`, and the three steps may be repeated.
 */
final readonly class CompleteTransfer implements AuditableCommand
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
        return ['action' => 'transfer'];
    }
}
