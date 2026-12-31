<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff delete one photo or video of a sent questionnaire; its row stays. `RemoveFile` is the person's, before sending.
 */
final readonly class DeleteFile implements AuditableCommand
{
    public function __construct(
        public string $invitationId,
        public string $fileId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('contribution_invitation', $this->invitationId);
    }

    public function auditSummary(): array
    {
        return ['action' => 'delete_file', 'file' => $this->fileId];
    }
}
