<?php

declare(strict_types=1);

namespace App\Venues\Command;

/**
 * Recompute the regions of every venue (#60), after a region's rule changed or on a deploy.
 * A dry run counts what would change and writes nothing. The handler answers a
 * RecomputeRegionsResult.
 */
final readonly class RecomputeVenueRegions
{
    public function __construct(
        public bool $dryRun = false,
    ) {
    }
}
