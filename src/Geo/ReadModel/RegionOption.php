<?php

declare(strict_types=1);

namespace App\Geo\ReadModel;

/**
 * A region a venue can state itself in.
 */
final readonly class RegionOption
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
    ) {
    }
}
