<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\Profession;
use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff invite a person to contribute (R-87, R-99). The id comes from the caller, from EntityId::generate(). The
 * audit summary leaves out everything about the person, and the token.
 */
final readonly class CreateInvitation implements AuditableCommand
{
    public function __construct(
        public string $id,
        public InvitationKind $kind,
        public string $name,
        public ?string $email,
        public ?Profession $profession,
        public ?string $venueId,
        public ?string $note,
        public ?string $topicId = null,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('contribution_invitation', $this->id);
    }

    public function auditSummary(): array
    {
        return ['kind' => $this->kind->value, 'venue' => $this->venueId, 'topic' => $this->topicId];
    }
}
