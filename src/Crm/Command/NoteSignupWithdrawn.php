<?php

declare(strict_types=1);

namespace App\Crm\Command;

/**
 * A venue went back from a paid package before it ordered (#131). Not auditable, as `RecordSelfSignup`.
 */
final readonly class NoteSignupWithdrawn
{
    public function __construct(
        public string $venueId,
    ) {
    }
}
