<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Venues\ValueObject\Package;

/**
 * «Annehmen» on an entry with an order wins its deal (#131). The answer is the id of the deal it won, or null when a
 * deal of this venue was won before. Not auditable: the `WinDeal` inside is.
 */
final readonly class WinSelfSignup
{
    public function __construct(
        public string $companyId,
        public string $venueId,
        public Package $package,
        public int $amountRappen,
    ) {
    }
}
