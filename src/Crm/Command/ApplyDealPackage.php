<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Package;

/**
 * "Paket auf Eintrag anwenden" (CRM-8, #65): a won deal gives its venue the package it sold. `expected` is the venue's
 * package the staff member saw; another one under the lock is stale. The deal's audit row says who applied it, the
 * nested `ChangeVenuePackage` writes the venue's: one fact each (D19). The handler answers what that command answered:
 * whether an invoice is due.
 */
final readonly class ApplyDealPackage implements AuditableCommand
{
    public function __construct(
        public string $dealId,
        public Package $expected,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->dealId);
    }

    public function auditSummary(): array
    {
        return ['expected' => $this->expected->value];
    }
}
