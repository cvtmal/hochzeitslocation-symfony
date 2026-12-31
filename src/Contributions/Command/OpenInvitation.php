<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * The invited person has visited the link. Not audited: the audit log holds what staff do.
 */
final readonly class OpenInvitation
{
    public function __construct(
        public string $id,
    ) {
    }
}
