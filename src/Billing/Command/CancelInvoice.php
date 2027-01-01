<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Cancels an open invoice without a payment in the billing system. May be repeated after BillingUnavailable.
 */
final readonly class CancelInvoice implements AuditableCommand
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
        return ['action' => 'cancelled'];
    }
}
