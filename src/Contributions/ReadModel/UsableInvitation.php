<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;

/**
 * An invitation whose link works: neither locked nor expired. What the public page may know.
 */
final readonly class UsableInvitation
{
    public function __construct(
        public string $id,
        public InvitationKind $kind,
        public string $name,
        public InvitationState $state,
        public ?Profession $profession,
        public ?string $venueId,
        public ?string $venueLabel,
    ) {
    }
}
