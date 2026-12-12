<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Geo\ReadModel\TownLocator;
use App\Venues\ValueObject\TownText;
use Doctrine\DBAL\Connection;

/**
 * The published venues whose place data the regions (#60) cannot work with, by number: no town, no
 * coordinates, or coordinates outside their canton. A region's rule matches by town, canton and distance, so
 * these are the venues staff should look at. Read by `app:venues:report-place-gaps`.
 */
final class VenuePlaceGaps
{
    public function __construct(
        private readonly Connection $connection,
        private readonly TownLocator $towns,
    ) {
    }

    /**
     * @return list<VenuePlaceGap>
     */
    public function withoutTown(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            "SELECT v.number, v.name FROM venues v WHERE v.status = 'published' AND v.town_id IS NULL ORDER BY v.number",
        );

        return array_map(static fn (array $row): VenuePlaceGap => new VenuePlaceGap((int) $row['number'], (string) $row['name']), $rows);
    }

    /**
     * @return list<VenueWithoutCoordinates>
     */
    public function withoutCoordinates(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT v.number, v.name, EXTRACT(EPOCH FROM v.updated_at)::bigint::text AS loaded_at,
                       v.zip, tw.name AS town_name, v.canton_code, v.street,
                       v.distance_station_km::text AS station_km, v.station_name,
                       v.distance_highway_km::text AS highway_km, v.highway_name,
                       v.distance_airport_km::text AS airport_km, v.airport_name
                FROM venues v
                LEFT JOIN towns tw ON tw.id = v.town_id
                WHERE v.status = 'published' AND v.lat IS NULL
                ORDER BY v.number
                SQL,
        );

        return array_map(static fn (array $row): VenueWithoutCoordinates => new VenueWithoutCoordinates(
            (int) $row['number'],
            (string) $row['name'],
            (string) $row['loaded_at'],
            null === $row['zip'] || null === $row['town_name'] ? null : TownText::format((string) $row['zip'], (string) $row['town_name']),
            self::text($row['canton_code']),
            self::text($row['street']),
            self::text($row['station_km']),
            self::text($row['station_name']),
            self::text($row['highway_km']),
            self::text($row['highway_name']),
            self::text($row['airport_km']),
            self::text($row['airport_name']),
        ), $rows);
    }

    /**
     * One nearest-town lookup per venue with coordinates and a canton, so this is for the console, not a page.
     *
     * @return list<VenueOutsideCanton>
     */
    public function outsideCanton(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT v.number, v.name, v.canton_code, v.lat, v.lng
                FROM venues v
                WHERE v.status = 'published' AND v.lat IS NOT NULL AND v.canton_code IS NOT NULL
                ORDER BY v.number
                SQL,
        );

        $outside = [];
        foreach ($rows as $row) {
            $cantonCode = (string) $row['canton_code'];
            $nearest = $this->towns->nearest((float) $row['lat'], (float) $row['lng']);
            if (null === $nearest) {
                $outside[] = new VenueOutsideCanton((int) $row['number'], (string) $row['name'], $cantonCode, null, null, null);
            } elseif ($nearest->cantonCode !== $cantonCode) {
                $outside[] = new VenueOutsideCanton(
                    (int) $row['number'],
                    (string) $row['name'],
                    $cantonCode,
                    TownText::format($nearest->zip, $nearest->name),
                    $nearest->cantonCode,
                    $nearest->distanceKm,
                );
            }
        }

        return $outside;
    }

    private static function text(mixed $value): ?string
    {
        return null === $value ? null : (string) $value;
    }
}
