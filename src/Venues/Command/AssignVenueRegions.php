<?php

declare(strict_types=1);

namespace App\Venues\Command;

/**
 * Recompute one venue's regions after its place changed (#60): the rules' matches, what was
 * stated by hand, one primary. Dispatched by the handlers that create, relocate or import a
 * venue, inside their transaction. Not audited: the write that caused it is.
 */
final readonly class AssignVenueRegions
{
    public function __construct(
        public int $venueNumber,
    ) {
    }
}
