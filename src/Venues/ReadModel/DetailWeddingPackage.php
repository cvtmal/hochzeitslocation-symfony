<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Venues\ValueObject\PriceUnit;

/**
 * One Hochzeitspaket (#70, #77). `price` is in whole francs, per guest or flat as `unit` says.
 */
final readonly class DetailWeddingPackage
{
    public function __construct(
        public string $title,
        public int $price,
        public PriceUnit $unit,
        public ?string $content,
        public ?int $minGuests,
    ) {
    }
}
