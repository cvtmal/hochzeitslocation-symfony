<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The towns of the region editor (#76): the search behind its town combobox, the towns picked
 * there, and the names of the municipalities a rule lists. A rule stores BFS numbers and circle
 * centres, never a town id (#60, D1), so the editor turns a picked id into one of those here.
 */
final class RegionTownQuery
{
    private const int MIN_LENGTH = 2;
    private const int LIMIT = 8;

    /** ZIP prefix; an exact ZIP first, then by population (PlaceLookup::townsByZip()). */
    private const string BY_ZIP_SQL = <<<'SQL'
        SELECT id, name, zip, canton_code, bfs_number, lat, lng
        FROM (
            SELECT DISTINCT ON (t.id) t.id, t.name, tz.zip, t.canton_code, t.bfs_number, t.lat, t.lng, t.population
            FROM town_zips tz
            JOIN towns t ON t.id = tz.town_id
            WHERE tz.zip LIKE :prefix || '%'
            ORDER BY t.id, tz.zip
        ) matches
        ORDER BY zip = :prefix DESC, population DESC, name
        LIMIT :limit
        SQL;

    /**
     * Name prefix, word prefix, then trigram, through Geo's folds so `idx_towns_search_key`
     * serves it (PlaceLookup::townsByName(), without its short-query ZIP-count rank).
     */
    private const string BY_NAME_SQL = <<<'SQL'
        WITH q AS (SELECT geo_fold_de(:q) AS de, geo_fold(:q) AS plain)
        SELECT id, name, zip, canton_code, bfs_number, lat, lng
        FROM (
            SELECT t.id, t.name, t.zip, t.canton_code, t.bfs_number, t.lat, t.lng, t.population,
                CASE
                    WHEN geo_fold_de(t.name) LIKE q.de || '%' OR geo_fold(t.name) LIKE q.plain || '%' THEN 0
                    WHEN geo_search_key(t.name) LIKE '% ' || q.de || '%' OR geo_search_key(t.name) LIKE '% ' || q.plain || '%' THEN 1
                    ELSE 2
                END AS rank
            FROM towns t, q
            WHERE q.de <> ''
              AND (geo_fold_de(t.name) LIKE q.de || '%'
                OR geo_fold(t.name) LIKE q.plain || '%'
                OR geo_search_key(t.name) LIKE '% ' || q.de || '%'
                OR geo_search_key(t.name) LIKE '% ' || q.plain || '%'
                OR q.de <% geo_search_key(t.name))
        ) matches
        ORDER BY rank, population DESC, name
        LIMIT :limit
        SQL;

    private const string BY_IDS_SQL = <<<'SQL'
        SELECT id, name, zip, canton_code, bfs_number, lat, lng
        FROM towns
        WHERE id IN (:ids)
        SQL;

    /** The localities of each municipality, the most populous first. */
    private const string MUNICIPALITY_LABELS_SQL = <<<'SQL'
        SELECT bfs_number, string_agg(name, ', ' ORDER BY population DESC, name) AS names
        FROM towns
        WHERE bfs_number IN (:numbers)
        GROUP BY bfs_number
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Towns by ZIP prefix (digits only) or by name; none below two characters, at most eight.
     *
     * @return list<RegionTown>
     */
    public function search(string $q): array
    {
        $q = trim($q);
        if (mb_strlen($q) < self::MIN_LENGTH) {
            return [];
        }
        $rows = 1 === preg_match('/^\d{1,4}$/', $q)
            ? $this->connection->fetchAllAssociative(self::BY_ZIP_SQL, ['prefix' => $q, 'limit' => self::LIMIT])
            : $this->connection->fetchAllAssociative(self::BY_NAME_SQL, ['q' => $q, 'limit' => self::LIMIT]);

        return array_map(self::town(...), $rows);
    }

    /**
     * The towns of the given ids, keyed by id; an unknown id, or one that is no UUID, is left out.
     *
     * @param list<string> $ids
     *
     * @return array<string, RegionTown>
     */
    public function byIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (string $id): bool => Uuid::isValid($id))));
        if ([] === $ids) {
            return [];
        }
        $towns = [];
        foreach ($this->connection->fetchAllAssociative(self::BY_IDS_SQL, ['ids' => $ids], ['ids' => ArrayParameterType::STRING]) as $row) {
            $town = self::town($row);
            $towns[$town->id] = $town;
        }

        return $towns;
    }

    /**
     * The town names of each BFS number, "Meilen" or "Horgen, Arn"; a number without a town
     * is left out.
     *
     * @param list<int> $numbers
     *
     * @return array<int, string>
     */
    public function municipalityLabels(array $numbers): array
    {
        if ([] === $numbers) {
            return [];
        }
        $labels = [];
        foreach ($this->connection->fetchAllAssociative(self::MUNICIPALITY_LABELS_SQL, ['numbers' => $numbers], ['numbers' => ArrayParameterType::INTEGER]) as $row) {
            $labels[self::int($row['bfs_number'])] = self::string($row['names']);
        }
        ksort($labels);

        return $labels;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function town(array $row): RegionTown
    {
        return new RegionTown(
            self::string($row['id']),
            self::string($row['name']),
            self::string($row['zip']),
            self::string($row['canton_code']),
            self::int($row['bfs_number']),
            self::float($row['lat']),
            self::float($row['lng']),
        );
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }

    private static function float(mixed $value): float
    {
        return is_numeric($value) ? (float) $value : 0.0;
    }
}
