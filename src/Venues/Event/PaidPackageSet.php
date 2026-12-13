<?php

declare(strict_types=1);

namespace App\Venues\Event;

use App\Venues\ValueObject\Package;

/**
 * A venue's package changed to a paid one (G15): Gratis → Standard or Premium, and Standard ↔ Premium. Never for the
 * same package again, a return to Gratis, an award on its own, the content import or the demo data.
 */
final readonly class PaidPackageSet
{
    public function __construct(
        public string $venueId,
        public Package $package,
    ) {
    }
}
