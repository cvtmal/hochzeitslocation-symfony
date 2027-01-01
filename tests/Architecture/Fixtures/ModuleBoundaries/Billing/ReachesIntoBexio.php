<?php

declare(strict_types=1);

namespace App\Billing\Probe;

use App\Billing\Adapter\Bexio\BexioCard;

/**
 * Exists only for ModuleBoundariesProbeTest: the forbidden edge Billing → its Bexio adapter, which must fail.
 */
final readonly class ReachesIntoBexio
{
    public function __construct(public BexioCard $card)
    {
    }
}
