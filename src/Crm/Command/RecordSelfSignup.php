<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Venues\ValueObject\Package;

/**
 * A venue chose a paid package while it enters its Location, or ordered it with the submit (#131). Not auditable: it is
 * a visitor's action, and the timeline entry is its record. `$amountRappen` is the first year's price, from Portal.
 */
final readonly class RecordSelfSignup
{
    public function __construct(
        public string $companyId,
        public string $venueId,
        public Package $package,
        public int $amountRappen,
        public bool $ordered,
    ) {
    }
}
