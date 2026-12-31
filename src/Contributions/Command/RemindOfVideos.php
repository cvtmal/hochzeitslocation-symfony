<?php

declare(strict_types=1);

namespace App\Contributions\Command;

/**
 * Tells staff which videos the nightly purge will soon delete, one mail per questionnaire. The handler returns how many
 * mails went out, or would go out with `dryRun`.
 */
final readonly class RemindOfVideos
{
    public function __construct(
        public bool $dryRun = false,
    ) {
    }
}
