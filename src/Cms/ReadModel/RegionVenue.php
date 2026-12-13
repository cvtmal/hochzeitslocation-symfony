<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Venues\ValueObject\VenueRegionSource;

/**
 * A venue in a region, on the region editor (#76): why it is there, and whether the region
 * is its primary one.
 */
final readonly class RegionVenue
{
    public function __construct(
        public int $number,
        public string $name,
        public VenueRegionSource $source,
        public bool $isPrimary,
    ) {
    }
}
