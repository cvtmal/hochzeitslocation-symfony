<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

/**
 * Why a venue is in a region: the region's rule matched its place, or the region was
 * stated for the venue by hand. Stored in `venue_regions.source` (chk_venue_regions_source).
 */
enum VenueRegionSource: string
{
    case Rule = 'rule';
    case Stated = 'stated';
}
