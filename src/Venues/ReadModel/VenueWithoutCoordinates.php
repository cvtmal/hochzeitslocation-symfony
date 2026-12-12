<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * A published venue without coordinates (#60), with what the address card would send back unchanged, so the
 * place report's `--fill` can save the town centre through RelocateVenue: the form token, the town as the card
 * shows it ("6010 Kriens", null without a town), canton, street and the three distances as decimal strings.
 */
final readonly class VenueWithoutCoordinates
{
    public function __construct(
        public int $number,
        public string $name,
        public string $loadedAt,
        public ?string $town,
        public ?string $cantonCode,
        public ?string $street,
        public ?string $stationKm,
        public ?string $stationName,
        public ?string $highwayKm,
        public ?string $highwayName,
        public ?string $airportKm,
        public ?string $airportName,
    ) {
    }
}
