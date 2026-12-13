<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The owner's reminder to invoice a location whose package changed to a paid one (G15, #65), on its company and due
 * the same Zurich day. The app holds no invoice: this is a to-do and nothing else. The id comes from
 * EntityId::generate() before dispatch.
 */
final readonly class CreateInvoiceTask implements AuditableCommand
{
    public function __construct(
        public string $id,
        public string $companyId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('task', $this->id);
    }

    public function auditSummary(): array
    {
        return ['on' => 'company', 'invoice' => true];
    }
}
