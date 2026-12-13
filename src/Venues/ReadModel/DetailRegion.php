<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * The venue's primary region (#60's `venue_regions.is_primary`), for the breadcrumb and its link to
 * the region's landing page (`listing_landing` with the slug).
 */
final readonly class DetailRegion
{
    public function __construct(
        public string $slug,
        public string $name,
    ) {
    }
}
