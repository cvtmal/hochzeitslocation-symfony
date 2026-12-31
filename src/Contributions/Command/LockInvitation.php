<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff lock an invitation: its link answers as if it did not exist (R-87).
 */
final readonly class LockInvitation implements AuditableCommand
{
    public function __construct(
        public string $id,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('contribution_invitation', $this->id);
    }

    public function auditSummary(): array
    {
        return ['action' => 'lock'];
    }
}
