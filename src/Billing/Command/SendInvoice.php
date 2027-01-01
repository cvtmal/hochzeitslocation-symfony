<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Mails an issued invoice through the billing system. After BillingUnavailable the mail may be out, so a person
 * decides whether to repeat.
 */
final readonly class SendInvoice implements AuditableCommand
{
    public function __construct(
        public string $invoiceId,
        public string $to,
        public string $subject,
        public string $text,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('invoice', $this->invoiceId);
    }

    public function auditSummary(): array
    {
        return ['action' => 'sent'];
    }
}
