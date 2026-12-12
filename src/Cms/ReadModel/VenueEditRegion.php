<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One region of the venue as the card "Regionen" (#60) lists it: `type` is `Geo\ValueObject\RegionType`'s
 * value, `source` is `Venues\ValueObject\VenueRegionSource`'s, both verbatim from the database.
 */
final readonly class VenueEditRegion
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public string $type,
        public string $source,
        public bool $isPrimary,
        public bool $primaryLocked,
    ) {
    }
}
