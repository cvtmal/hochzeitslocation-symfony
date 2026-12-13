<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Venues\ValueObject\PartnerCategory;

/**
 * One `venue_partners` row as the card "Partner-Dienstleister" (#70) loads it, verbatim.
 */
final readonly class VenueEditPartner
{
    public function __construct(
        public int $position,
        public PartnerCategory $category,
        public string $name,
        public ?string $website,
    ) {
    }
}
