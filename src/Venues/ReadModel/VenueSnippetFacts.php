<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * What the built meta description (#89) needs beyond VenueDetail. `freeCeremony`: a free ceremony, indoors or
 * outdoors. `outdoors`: a ceremony or a meal outdoors. `overnight`: rooms on site or the tick. `garden`: the tick.
 * The region is one that can be stated and that the venue is truly in, null when there is none.
 */
final readonly class VenueSnippetFacts
{
    public function __construct(
        public bool $freeCeremony,
        public bool $outdoors,
        public bool $overnight,
        public bool $garden,
        public ?string $regionSlug = null,
        public ?string $regionName = null,
        public bool $regionIsLake = false,
    ) {
    }
}
