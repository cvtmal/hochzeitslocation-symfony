<?php

declare(strict_types=1);

namespace App\Geo\Command;

use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionType;

/**
 * Create a region (`$id` null) or change the one with that id. The handler answers the
 * region's id.
 */
final readonly class SaveRegion
{
    public function __construct(
        public ?string $id,
        public string $slug,
        public string $name,
        public RegionType $type,
        public ?string $parentId,
        public string $mainKeyword,
        public bool $isLake,
        public bool $stated,
        public RegionRule $rule,
    ) {
    }
}
