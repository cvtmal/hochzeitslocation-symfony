<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Billing\ValueObject\ConnectionTokens;
use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Stores a fresh connection to the billing system (`admin` only, decided by the controller).
 */
final readonly class ConnectBilling implements AuditableCommand
{
    public function __construct(
        #[\SensitiveParameter]
        public ConnectionTokens $tokens,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('billing_settings', 'bexio');
    }

    public function auditSummary(): array
    {
        return ['connection' => 'connected'];
    }
}
