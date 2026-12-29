<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Package;

/**
 * Gives a venue a paid package it did not buy (issue #23, `app:venues:grant-premium`). A venue with a bought
 * package keeps it: the handler answers false then. The grant is no sale and no content edit, so it asks for no
 * invoice and leaves the folder import open. `RevokeGrantedPackage` takes it back.
 */
final readonly class GrantVenuePackage implements AuditableCommand
{
    public function __construct(
        public int $venueNumber,
        public Package $package,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('venue', (string) $this->venueNumber);
    }

    public function auditSummary(): array
    {
        return ['changed' => ['package', 'granted'], 'package' => $this->package->value, 'granted' => true];
    }
}
