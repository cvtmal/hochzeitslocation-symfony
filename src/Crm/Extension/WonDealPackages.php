<?php

declare(strict_types=1);

namespace App\Crm\Extension;

use App\Crm\ReadModel\DealActivationQuery;
use App\Portal\Extension\OrderedPackages;

/**
 * An ordered package is the one of a won deal that waits for its activation.
 */
final readonly class WonDealPackages implements OrderedPackages
{
    public function __construct(
        private DealActivationQuery $deals,
    ) {
    }

    public function waiting(array $venueNumbers): array
    {
        return $this->deals->waitingPackages($venueNumbers);
    }
}
