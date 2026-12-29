<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenuePlace;

/**
 * One venue card of the listing (LP-2): everything the card renders, including its first
 * eight venue-level photos in position order, and its tags: the Haupt-Art and the Stile
 * (#59; a VenueKind value, NULL only without one, and `style` codes in vocabulary order),
 * then the owner's price level and ambience (LP-7, both NULL when not stated).
 * `expertRecommended` is the badge «Von Profis empfohlen» (#22): a published report about the venue.
 */
final readonly class ListingCard
{
    /**
     * @param list<string>    $styles every `style` code of the venue, in vocabulary order; the card shows the first two
     * @param list<CardPhoto> $photos at most 8, in position order
     */
    public function __construct(
        public string $id,
        public int $number,
        public string $slug,
        public string $name,
        public Package $package,
        public ?Award $award,
        public ?int $capacityMin,
        public int $capacityMax,
        public VenuePlace $place,
        public string $summary,
        public ?PriceLevel $priceLevel,
        public ?string $ambience,
        public ?string $mainKind,
        public array $styles,
        public array $photos,
        public bool $expertRecommended,
    ) {
    }
}
