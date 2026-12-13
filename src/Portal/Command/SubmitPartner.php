<?php

declare(strict_types=1);

namespace App\Portal\Command;

use App\Portal\ValueObject\PartnerCategory;
use App\Venues\ValueObject\VenueKind;

/**
 * The partner form on /backlink was sent (#84, R-50). The logo is the uploaded temp file; the handler copies it,
 * renders its S9 variants and answers the new submission's id.
 */
final readonly class SubmitPartner
{
    public function __construct(
        public string $name,
        public string $website,
        public string $email,
        public PartnerCategory $category,
        public ?VenueKind $venueKind,
        public ?string $regionId,
        public string $logoPath,
        public string $logoMime,
    ) {
    }
}
