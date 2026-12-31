<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Removes the photo of the hosts (#96) with its files; nothing happens without one.
 */
final readonly class RemoveVenueHostsPhoto implements AuditableCommand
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
        // Never empty: chk_admin_audit_log_changes wants a JSON object, and [] is stored as a list.
        return ['photo' => 'hosts'];
    }
}
