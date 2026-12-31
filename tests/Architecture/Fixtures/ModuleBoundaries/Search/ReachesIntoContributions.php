<?php

declare(strict_types=1);

namespace App\Search\Probe;

use App\Contributions\Probe\InvitationCard;

/**
 * Exists only for ModuleBoundariesProbeTest: the forbidden edge Search → Contributions, which must fail.
 */
final readonly class ReachesIntoContributions
{
    public function __construct(public InvitationCard $card)
    {
    }
}
