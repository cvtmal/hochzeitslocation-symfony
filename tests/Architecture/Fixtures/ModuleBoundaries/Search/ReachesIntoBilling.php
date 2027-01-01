<?php

declare(strict_types=1);

namespace App\Search\Probe;

use App\Billing\Probe\InvoiceCard;

/**
 * Exists only for ModuleBoundariesProbeTest: the forbidden edge Search → Billing, which must fail.
 */
final readonly class ReachesIntoBilling
{
    public function __construct(public InvoiceCard $card)
    {
    }
}
