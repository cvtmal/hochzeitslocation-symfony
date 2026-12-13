<?php

declare(strict_types=1);

namespace App\Venues;

use App\Geo\ReadModel\TransportPointLocator;
use App\Geo\ValueObject\TransportKind;
use App\Venues\Entity\Venue;

/**
 * Writes a venue's three distance pairs (station, motorway exit, airport) from its coordinates and the nearest
 * point of each kind in `transport_points` (#85, P-4, P-7), as VenueRegionSet does for the regions:
 *
 * - a venue without coordinates keeps its pairs;
 * - a pair set by hand (`distance_*_manual`) is left alone;
 * - a kind with no row in `transport_points` leaves its pair alone, so an empty table (before the first
 *   import, or an `app_test` without points) never blanks a value;
 * - nothing of a loaded kind within its radius gives an empty pair.
 *
 * The venue is written through changeDistances() only when a pair differs. It never flushes: the caller's
 * transaction (the bus) or batch does.
 */
final class VenueDistances
{
    public function __construct(
        private readonly TransportPointLocator $locator,
    ) {
    }

    /**
     * @return bool whether a pair changed (with $dryRun: would change)
     */
    public function recompute(Venue $venue, bool $dryRun = false): bool
    {
        $lat = $venue->lat();
        $lng = $venue->lng();
        if (null === $lat || null === $lng) {
            return false;
        }

        $current = [
            TransportKind::Station->value => [$venue->distanceStationKm(), $venue->stationName(), $venue->isDistanceStationManual()],
            TransportKind::MotorwayExit->value => [$venue->distanceHighwayKm(), $venue->highwayName(), $venue->isDistanceHighwayManual()],
            TransportKind::Airport->value => [$venue->distanceAirportKm(), $venue->airportName(), $venue->isDistanceAirportManual()],
        ];

        $pairs = [];
        $changed = false;
        foreach (TransportKind::cases() as $kind) {
            [$km, $name, $manual] = $current[$kind->value];
            $stored = [null === $km ? null : \sprintf('%.1f', $km), $name];
            if ($manual || !$this->locator->hasKind($kind)) {
                $pairs[$kind->value] = $stored;
                continue;
            }

            $match = $this->locator->nearest($kind, $lat, $lng);
            $pairs[$kind->value] = null === $match ? [null, null] : [\sprintf('%.1f', $match->km), $match->name];
            if ($pairs[$kind->value] !== $stored) {
                $changed = true;
            }
        }

        if ($changed && !$dryRun) {
            $venue->changeDistances(
                $pairs[TransportKind::Station->value][0],
                $pairs[TransportKind::Station->value][1],
                $pairs[TransportKind::MotorwayExit->value][0],
                $pairs[TransportKind::MotorwayExit->value][1],
                $pairs[TransportKind::Airport->value][0],
                $pairs[TransportKind::Airport->value][1],
            );
        }

        return $changed;
    }
}
