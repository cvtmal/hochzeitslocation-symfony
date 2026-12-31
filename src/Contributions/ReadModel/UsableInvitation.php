<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;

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
    ) {
    }
}
