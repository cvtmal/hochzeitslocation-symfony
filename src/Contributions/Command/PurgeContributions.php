<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * Deletes what the retention periods of the questionnaires no longer allow (#107, R-97); the handler returns a
 * `PurgedContributions` with what it deleted, or would delete with `dryRun`.
 */
final readonly class PurgeContributions
{
    public function __construct(
        public bool $dryRun = false,
    ) {
    }
}
