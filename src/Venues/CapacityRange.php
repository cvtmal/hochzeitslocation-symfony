<?php

declare(strict_types=1);

namespace App\Venues;

use App\Venues\Exception\VenueRuleViolation;

/**
 * The rule behind `chk_venues_capacity` and `chk_venues_capacity_ideal` (#90, R-67): minimum ≤ ideal from ≤ ideal to
 * ≤ maximum. The ideal range has both numbers or none.
 */
final class CapacityRange
{
    public static function check(?int $min, ?int $idealMin, ?int $idealMax, int $max): void
    {
        if (null !== $min && $min > $max) {
            throw VenueRuleViolation::capacityRange();
        }
        if (null === $idealMin && null === $idealMax) {
            return;
        }
        if (null === $idealMin || null === $idealMax) {
            throw VenueRuleViolation::capacityIdealIncomplete(null === $idealMin ? 'capacityIdealMin' : 'capacityIdealMax');
        }
        if ($idealMin > $idealMax) {
            throw VenueRuleViolation::capacityIdealRange();
        }
        if (null !== $min && $idealMin < $min) {
            throw VenueRuleViolation::capacityIdealOutside('capacityIdealMin');
        }
        if ($idealMax > $max) {
            throw VenueRuleViolation::capacityIdealOutside('capacityIdealMax');
        }
    }
}
