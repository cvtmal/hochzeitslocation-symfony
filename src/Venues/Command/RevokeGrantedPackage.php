<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Package;

/**
 * Takes a granted package back (issue #23): the venue is Gratis again and keeps its award. A bought package is
 * never touched: the handler answers false for a venue whose package is not granted.
 */
final readonly class RevokeGrantedPackage implements AuditableCommand
{
    public function __construct(
        public int $venueNumber,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('venue', (string) $this->venueNumber);
    }

    public function auditSummary(): array
    {
        return ['changed' => ['package', 'granted'], 'package' => Package::Free->value, 'granted' => false];
    }
}
