<?php

declare(strict_types=1);

namespace App\Geo\ReadModel;

/**
 * The nearest transport point of a kind: its name and the great-circle distance in km,
 * rounded to 0.1 (the precision of the venue's distance columns).
 */
final readonly class TransportPointMatch
{
    public function __construct(
        public string $name,
        public float $km,
    ) {
    }
}
