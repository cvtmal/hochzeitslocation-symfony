<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff turn a sent Location-Empfehlung into the draft of an Erfahrungsbericht (#106, R-96, R-102).
 */
final readonly class TakeOverExpertReport implements AuditableCommand
{
    /**
     * @param string|null $authorId an existing author; null: create one from the answers
     * @param string|null $venueId  used only when the answers name no venue of the list
     */
    public function __construct(
        public string $invitationId,
        public ?string $authorId = null,
        public ?string $venueId = null,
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
