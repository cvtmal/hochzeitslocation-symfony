<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;

/**
 * Sets what the venue bought and the award staff gave it, with no form state (#65, S19): the values are written
 * together, so a caller that means to keep one passes the venue's present value. The same values change nothing.
 * `granted` (issue #23) says the package is given, not bought; it counts only with a paid package. The handler
 * answers whether the venue now has a bought package it did not have before (G15).
 */
final readonly class ChangeVenuePackage implements AuditableCommand
{
    public function __construct(
        public int $venueNumber,
        public Package $package,
        public ?Award $award,
        public bool $granted = false,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('venue', (string) $this->venueNumber);
    }

    public function auditSummary(): array
    {
        return [
            'changed' => ['package', 'award', 'granted'],
            'package' => $this->package->value,
            'award' => $this->award?->value,
            'granted' => $this->granted && $this->package->isPaid(),
        ];
    }
}
