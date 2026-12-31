<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;

/**
 * One invitation for its back-office screen.
 */
final readonly class InvitationDetail
{
    public function __construct(
        public string $id,
        public InvitationKind $kind,
        public string $name,
        public ?string $email,
        public ?Profession $profession,
        public ?string $venueName,
        public ?string $topicId,
        public ?string $topic,
        public ?string $note,
        public InvitationState $state,
        public string $token,
        public bool $locked,
        public bool $expired,
        public \DateTimeImmutable $expiresAt,
        public ?\DateTimeImmutable $lastActivityAt,
        public \DateTimeImmutable $createdAt,
    ) {
    }
}
