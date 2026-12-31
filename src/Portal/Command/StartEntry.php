<?php

declare(strict_types=1);

namespace App\Portal\Command;

/**
 * A manager begins to enter a location (#97). The handler returns the draft's id: the manager's draft without an
 * answer if there is one, else a new one, up to `CreateOwnLocation::MAX_UNFINISHED`.
 */
final readonly class StartEntry
{
    public function __construct(
        public string $portalUserId,
    ) {
    }
}
