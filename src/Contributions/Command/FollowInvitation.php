<?php

declare(strict_types=1);

namespace App\Contributions\Command;

use App\Contributions\ValueObject\InvitationState;

/**
 * An invitation has reached a state, which its topic follows (R-105). Not audited: the audit log holds what staff do.
 */
final readonly class FollowInvitation
{
    public function __construct(
        public string $invitationId,
        public InvitationState $state,
    ) {
    }
}
