<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff delete an invitation for good (R-87).
 */
final readonly class DeleteInvitation implements AuditableCommand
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
        return ['action' => 'delete'];
    }
}
