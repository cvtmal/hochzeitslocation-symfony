<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;

/**
 * One row of the back-office list (R-90).
 */
final readonly class InvitationRow
{
    public function __construct(
        public string $id,
        public InvitationKind $kind,
        public string $name,
        public ?string $venueName,
        public ?string $topic,
        public InvitationState $state,
        public string $token,
        public bool $locked,
        public bool $expired,
        public ?\DateTimeImmutable $lastActivityAt,
    ) {
    }
}
