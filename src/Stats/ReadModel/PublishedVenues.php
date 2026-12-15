<?php

declare(strict_types=1);

namespace App\Stats\ReadModel;

/**
 * The published venues per package, and how many of them were created since a given moment.
 */
final readonly class PublishedVenues
{
    public function __construct(
        public int $premium,
        public int $standard,
        public int $free,
        public int $new,
    ) {
    }

    public function total(): int
    {
        return $this->premium + $this->standard + $this->free;
    }
}
