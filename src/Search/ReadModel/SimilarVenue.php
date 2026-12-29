<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenuePlace;

/**
 * One card of "Ähnliche Locations" on the detail page (DP-15): photo, badges, name, town,
 * capacity.
 */
final readonly class SimilarVenue
{
    public function __construct(
        public string $id,
        public int $number,
        public string $slug,
        public string $name,
        public Package $package,
        public ?Award $award,
        public VenuePlace $place,
        public ?int $capacityMin,
        public int $capacityMax,
        public ?CardPhoto $photo,
        public bool $expertRecommended,
    ) {
    }
}
