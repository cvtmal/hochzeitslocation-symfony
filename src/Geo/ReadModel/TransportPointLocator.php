<?php

declare(strict_types=1);

namespace App\Geo\ReadModel;

use App\Geo\ValueObject\TransportKind;
use Doctrine\DBAL\Connection;

/**
 * Nearest station, motorway exit or airport of a point (#85), on cube + earthdistance as
 * TownLocator::nearest(): earth_box() lets the GiST index idx_transport_points_earth
 * prefilter within the kind's radius, earth_distance() orders.
 */
final class TransportPointLocator
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Whether any point of the kind is loaded. A caller leaves a distance alone when none is,
     * so an empty table (before the first import) never blanks a value.
     */
    public function hasKind(TransportKind $kind): bool
    {
        return false !== $this->connection->fetchOne(
            'SELECT 1 FROM transport_points WHERE kind = :kind LIMIT 1',
            ['kind' => $kind->value],
        );
    }

    /**
     * The nearest point of the kind within its radius (TransportKind::radiusKm()), else null.
     */
    public function nearest(TransportKind $kind, float $lat, float $lng): ?TransportPointMatch
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                WITH p AS MATERIALIZED (SELECT ll_to_earth(:lat, :lng) AS e)
                SELECT t.name, earth_distance(p.e, ll_to_earth(t.lat, t.lng)) / 1000 AS distance_km
                FROM transport_points t CROSS JOIN p
                WHERE t.kind = :kind
                  AND earth_box(p.e, :metres) @> ll_to_earth(t.lat, t.lng)
                  AND earth_distance(p.e, ll_to_earth(t.lat, t.lng)) <= :metres
                ORDER BY distance_km, t.name
                LIMIT 1
                SQL,
            ['lat' => $lat, 'lng' => $lng, 'kind' => $kind->value, 'metres' => $kind->radiusKm() * 1000],
        );
        if (false === $row) {
            return null;
        }
        \assert(\is_string($row['name']));
        \assert(is_numeric($row['distance_km']));

        return new TransportPointMatch($row['name'], round((float) $row['distance_km'], 1));
    }
}
