<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff delete a topic for good (R-103); refused while it has invitations.
 */
final readonly class DeleteTopic implements AuditableCommand
{
    public function __construct(
        public string $id,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('contribution_topic', $this->id);
    }

    public function auditSummary(): array
    {
        return ['action' => 'delete'];
    }
}
