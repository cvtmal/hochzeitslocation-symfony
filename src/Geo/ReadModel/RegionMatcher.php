<?php

declare(strict_types=1);

namespace App\Geo\ReadModel;

use App\Geo\ValueObject\RegionRulePart;
use App\Geo\ValueObject\RegionType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * "Which regions hold this place?", by the three parts of `regions.rule`: the town's BFS
 * number in `municipalities`, the given canton code in `cantons`, the point inside a circle
 * (cube + earthdistance). The point is the given coordinates, else the town's; the canton is
 * the given code only, never the town's. Containment uses `@>`, never the JSONB `?` operator,
 * which DBAL would read as a positional parameter.
 */
final class RegionMatcher
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<RegionMatch> by slug; [] when nothing is given or nothing matches
     */
    public function forPlace(?string $cantonCode, ?string $townId, ?float $lat, ?float $lng): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                WITH place AS MATERIALIZED (
                    SELECT CAST(:canton AS TEXT) AS canton_code, t.bfs_number,
                           COALESCE(CAST(:lat AS DOUBLE PRECISION), t.lat) AS lat,
                           COALESCE(CAST(:lng AS DOUBLE PRECISION), t.lng) AS lng
                    FROM (SELECT 1) AS one LEFT JOIN towns t ON t.id = CAST(:town AS UUID)
                )
                SELECT r.id, r.slug, r.name, r.type, r.is_lake, c.distance_km,
                       COALESCE(r.rule -> 'municipalities' @> to_jsonb(p.bfs_number), FALSE) AS by_municipality
                FROM regions r CROSS JOIN place p
                LEFT JOIN LATERAL (
                    SELECT MIN(earth_distance(ll_to_earth(p.lat, p.lng), ll_to_earth((x ->> 'lat')::float8, (x ->> 'lng')::float8))) / 1000 AS distance_km
                    FROM jsonb_array_elements(r.rule -> 'circles') AS x
                    WHERE p.lat IS NOT NULL
                      AND earth_distance(ll_to_earth(p.lat, p.lng), ll_to_earth((x ->> 'lat')::float8, (x ->> 'lng')::float8)) <= (x ->> 'km')::float8 * 1000
                ) c ON TRUE
                WHERE COALESCE(r.rule -> 'municipalities' @> to_jsonb(p.bfs_number), FALSE)
                   OR COALESCE(r.rule -> 'cantons' @> to_jsonb(p.canton_code), FALSE)
                   OR c.distance_km IS NOT NULL
                ORDER BY r.slug
                SQL,
            [
                'canton' => $cantonCode,
                'town' => null !== $townId && Uuid::isValid($townId) ? $townId : null,
                'lat' => $lat,
                'lng' => $lng,
            ],
        );

        return array_map(self::match(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function match(array $row): RegionMatch
    {
        \assert(\is_string($row['id']));
        \assert(\is_string($row['slug']));
        \assert(\is_string($row['name']));
        \assert(\is_string($row['type']));
        \assert(\is_bool($row['by_municipality']));
        \assert(\is_bool($row['is_lake']));
        \assert(null === $row['distance_km'] || is_numeric($row['distance_km']));

        $distanceKm = null === $row['distance_km'] ? null : (float) $row['distance_km'];
        $part = match (true) {
            $row['by_municipality'] => RegionRulePart::TownList,
            null !== $distanceKm => RegionRulePart::Circle,
            default => RegionRulePart::CantonList,
        };

        return new RegionMatch($row['id'], $row['slug'], $row['name'], RegionType::from($row['type']), $part, $distanceKm, $row['is_lake']);
    }
}
