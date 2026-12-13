<?php

declare(strict_types=1);

namespace App\Geo\ValueObject;

/**
 * An address swisstopo found (#85): WGS84 coordinates and its label without the `<b>` markup
 * ("Städtle 1 9490 Vaduz").
 */
final readonly class GeocodedPoint
{
    public function __construct(
        public float $lat,
        public float $lng,
        public string $label,
    ) {
    }
}
