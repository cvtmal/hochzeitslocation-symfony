<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * A published venue whose coordinates do not lie in its canton (#60): the town nearest to the pin is in
 * another canton, or there is no town within 20 km, and then the three nearest fields are null.
 */
final readonly class VenueOutsideCanton
{
    public function __construct(
        public int $number,
        public string $name,
        public string $cantonCode,
        public ?string $nearestTown,
        public ?string $nearestCantonCode,
        public ?float $distanceKm,
    ) {
    }
}
