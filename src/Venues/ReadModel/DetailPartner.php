<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Venues\ValueObject\PartnerCategory;

/**
 * One Partner-Dienstleister (#70, #77). `website` starts with `http://` or `https://` (chk_venue_partners_website).
 */
final readonly class DetailPartner
{
    public function __construct(
        public PartnerCategory $category,
        public string $name,
        public ?string $website,
    ) {
    }
}
