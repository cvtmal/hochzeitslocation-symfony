<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Venues\ValueObject\PriceUnit;

/**
 * One `venue_wedding_packages` row as the card "Hochzeitspakete" (#70) loads it, verbatim; the price in Rappen.
 */
final readonly class VenueEditWeddingPackage
{
    public function __construct(
        public int $position,
        public string $title,
        public int $priceRappen,
        public PriceUnit $priceUnit,
        public ?string $content,
        public ?int $minGuests,
    ) {
    }
}
