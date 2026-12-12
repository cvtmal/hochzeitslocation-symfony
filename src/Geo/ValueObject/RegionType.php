<?php

declare(strict_types=1);

namespace App\Geo\ValueObject;

/**
 * What a region is: a hub stands on its own, an area may hang below a hub. Stored in
 * `regions.type` (chk_regions_type); only an area may have a parent (chk_regions_parent).
 */
enum RegionType: string
{
    case Hub = 'hub';
    case Area = 'area';
}
