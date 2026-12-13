<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

/**
 * What VenueRegionSet did to one venue's regions (#60): whether its rows differ from before
 * (in a dry run: would differ), how many regions it has now, and whether a locked primary
 * region had to give way because the venue is no longer in it. `lakeAdded`: the venue is in a
 * lake region and got the term `setting.lake` (in a dry run: would get it), #68.
 */
final readonly class VenueRegionChange
{
    public function __construct(
        public bool $changed,
        public int $regionCount,
        public bool $lockedPrimaryLost,
        public bool $lakeAdded = false,
    ) {
    }
}
