<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Forgets the connection to the billing system; a stored access token is used again (`admin` only, decided by the
 * controller).
 */
final readonly class DisconnectBilling implements AuditableCommand
{
    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('billing_settings', 'bexio');
    }

    public function auditSummary(): array
    {
        return ['connection' => 'disconnected'];
    }
}
