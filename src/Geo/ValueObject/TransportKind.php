<?php

declare(strict_types=1);

namespace App\Geo\ValueObject;

/**
 * The kinds of rows in transport_points (#85); pinned to chk_transport_points_kind by
 * VocabularyChecksTest. The value is the CSV's and the column's `kind`.
 */
enum TransportKind: string
{
    case Station = 'station';
    case MotorwayExit = 'motorway_exit';
    case Airport = 'airport';

    /**
     * How far the nearest point of this kind is searched; beyond it a venue has none. Airports
     * are few (three), so their radius covers the whole country.
     */
    public function radiusKm(): float
    {
        return match ($this) {
            self::Station, self::MotorwayExit => 150.0,
            self::Airport => 400.0,
        };
    }
}
