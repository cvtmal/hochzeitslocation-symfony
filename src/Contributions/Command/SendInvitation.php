<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff send the personal link to the stored address (R-89).
 */
final readonly class SendInvitation implements AuditableCommand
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
        return ['action' => 'send'];
    }
}
