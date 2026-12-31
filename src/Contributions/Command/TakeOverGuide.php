<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff turn a sent Hochzeitstipp into the draft of a guide (#108, R-107). Its pictures follow with TakeOverPhotos.
 */
final readonly class TakeOverGuide implements AuditableCommand
{
    /**
     * @param string|null $authorId an existing author; null: create one from the answers
     */
    public function __construct(
        public string $invitationId,
        public ?string $authorId = null,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('contribution_invitation', $this->invitationId);
    }

    public function auditSummary(): array
    {
        return ['action' => 'take_over'];
    }
}
