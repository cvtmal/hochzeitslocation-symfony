<?php

declare(strict_types=1);

namespace App\Geo\ReadModel;

use App\Geo\ValueObject\RegionRulePart;
use App\Geo\ValueObject\RegionType;

/**
 * One region a place lies in, with the part of the region's rule that holds it. `distanceKm`
 * is the distance to the nearest circle that reaches the place, whatever the part; null when
 * no circle does. `isLake` is the region's `is_lake` (#68: a venue in a lake region is "Am See").
 */
final readonly class RegionMatch
{
    public function __construct(
        public string $regionId,
        public string $slug,
        public string $name,
        public RegionType $type,
        public RegionRulePart $part,
        public ?float $distanceKm,
        public bool $isLake = false,
    ) {
    }
}
