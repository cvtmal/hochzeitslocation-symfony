<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Venues\ValueObject\Package;

/**
 * Which packages are ordered but not active yet. The CRM implements it, because Portal may not use the CRM and the order
 * leaves the entry when it is accepted.
 */
interface OrderedPackages
{
    /**
     * @param list<int> $venueNumbers
     *
     * @return array<int, Package> by venue number, only the venues that wait
     */
    public function waiting(array $venueNumbers): array;
}
