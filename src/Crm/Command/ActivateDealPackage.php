<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Package;

/**
 * «Paket aktivieren» (S39): a won deal gives its venue the package it sold and starts its contract. `expected` is the
 * venue's package the staff member saw; another one under the lock is stale. The deal's audit row says who activated it
 * and for how long, the nested `ChangeVenuePackage` writes the venue's: one fact each (D19).
 */
final readonly class ActivateDealPackage implements AuditableCommand
{
    public function __construct(
        public string $dealId,
        public \DateTimeImmutable $startOn,
        public int $months,
        public Package $expected,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->dealId);
    }

    public function auditSummary(): array
    {
        return [
            'expected' => $this->expected->value,
            'start_on' => $this->startOn->format('Y-m-d'),
            'months' => $this->months,
        ];
    }
}
