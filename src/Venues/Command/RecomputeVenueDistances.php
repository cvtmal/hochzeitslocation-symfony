<?php

declare(strict_types=1);

namespace App\Venues\Command;

/**
 * Recompute the station, motorway exit and airport distances of every venue from its coordinates and
 * `transport_points` (#85), on a deploy after the points import, or by hand. A pair set by hand is kept. A dry
 * run counts what would change and writes nothing. The handler answers a RecomputeDistancesResult.
 */
final readonly class RecomputeVenueDistances
{
    public function __construct(
        public bool $dryRun = false,
    ) {
    }
}
