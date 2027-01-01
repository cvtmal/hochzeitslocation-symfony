<?php

declare(strict_types=1);

namespace App\Billing\Command;

use App\Billing\ValueObject\AccountIds;
use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Stores the access token, the client of the connection and the ids of the billing system (S34, `admin` only, decided
 * by the controller). The summary names the changed settings only, because two of them are secrets.
 */
final readonly class SaveBillingSettings implements AuditableCommand
{
    /**
     * @param list<string> $changed names of the changed settings
     */
    public function __construct(
        #[\SensitiveParameter]
        public ?string $apiToken,
        public AccountIds $ids,
        public array $changed,
        public ?string $clientId = null,
        #[\SensitiveParameter]
        public ?string $clientSecret = null,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('billing_settings', 'bexio');
    }

    public function auditSummary(): array
    {
        return ['changed' => $this->changed];
    }
}
