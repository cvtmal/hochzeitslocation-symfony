<?php

declare(strict_types=1);

namespace App\Contributions\Event;

use App\Contributions\ValueObject\InvitationState;

/**
 * An invitation was created (`Open`) or its state moved forward. Dispatched after the command committed.
 */
final readonly class InvitationStateChanged
{
    public function __construct(
        public string $invitationId,
        public InvitationState $state,
    ) {
    }
}
