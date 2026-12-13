<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Geo\ValueObject\RegionType;

/**
 * One row of the back office's region list (#76). `depth` is the region's level in the tree
 * (0 for a region without parent), `landingPageId` the id of its region page, if it has one.
 */
final readonly class RegionAdminRow
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public RegionType $type,
        public ?string $parentName,
        public int $depth,
        public bool $isLake,
        public bool $stated,
        public int $venueCount,
        public ?string $landingPageId,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
