<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Media\ValueObject\Picture;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenuePlace;

/**
 * A pin on the near-me map (#52): a published venue with its point, and its distance from the
 * visitor when there is one. Since #73 also its package (the pin's style) and its cover photo,
 * null when it has none, it is not processed yet, or the package shows no photo.
 */
final readonly class NearbyVenue
{
    public function __construct(
        public int $number,
        public string $name,
        public string $slug,
        public VenuePlace $place,
        public float $lat,
        public float $lng,
        public ?float $distanceKm,
        public Package $package,
        public ?Picture $photo,
    ) {
    }
}
