<?php

declare(strict_types=1);

namespace App\Venues\Command;

/**
 * Recompute one venue's regions after its place changed (#60): the rules' matches, what was
 * stated by hand, one primary. Dispatched by the handlers that create, relocate or import a
 * venue, inside their transaction. Not audited: the write that caused it is.
 *
 * `$purgeListings`: purge the listings after the commit when the set changed (#66: the
 * landing pages select by region). A caller that purges the listings itself anyway passes
 * false (a relocation's `VenueEditing::close()`, the import's one purge per run).
 */
final readonly class AssignVenueRegions
{
    public function __construct(
        public int $venueNumber,
        public bool $purgeListings = true,
    ) {
    }
}
