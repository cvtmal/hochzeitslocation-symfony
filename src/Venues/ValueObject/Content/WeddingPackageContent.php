<?php

declare(strict_types=1);

namespace App\Venues\ValueObject\Content;

use App\Venues\ValueObject\PriceUnit;

/**
 * One Hochzeitspaket of venue.yaml (#70); the list order is its position. The price is in Rappen.
 */
final readonly class WeddingPackageContent
{
    public function __construct(
        public string $title,
        public int $priceRappen,
        public PriceUnit $priceUnit,
        public ?string $content,
        public ?int $minGuests,
    ) {
    }
}
