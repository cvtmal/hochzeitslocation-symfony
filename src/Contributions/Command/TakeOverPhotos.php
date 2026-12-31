<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The next photos of a Hochzeitstipp that has a draft become article images (#108, R-107). A command of its own, so
 * that a picture never costs the draft.
 */
final readonly class TakeOverPhotos implements AuditableCommand
{
    public function __construct(
        public string $invitationId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('contribution_invitation', $this->invitationId);
    }

    public function auditSummary(): array
    {
        return ['action' => 'take_over_photos'];
    }
}
