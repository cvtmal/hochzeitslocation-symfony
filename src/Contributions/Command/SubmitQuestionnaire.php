<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * The invited person sends the saved answers. Not audited: the audit log holds what staff do.
 */
final readonly class SubmitQuestionnaire
{
    public function __construct(
        public string $invitationId,
    ) {
    }
}
