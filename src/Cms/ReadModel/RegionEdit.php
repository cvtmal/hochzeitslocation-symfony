<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionType;

/**
 * One region as the region editor (#76) loads it: every value `SaveRegion` takes, and the
 * id of its region page, if it has one.
 */
final readonly class RegionEdit
{
    public function __construct(
        public string $id,
        public string $slug,
        public string $name,
        public RegionType $type,
        public ?string $parentId,
        public string $mainKeyword,
        public bool $isLake,
        public bool $stated,
        public RegionRule $rule,
        public ?string $landingPageId,
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
