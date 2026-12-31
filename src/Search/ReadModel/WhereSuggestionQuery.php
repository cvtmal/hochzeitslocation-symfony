<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Geo\ReadModel\PlaceLookup;
use App\Geo\ValueObject\PlaceType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The home search's "Wo?" suggestions (#72): at most 4 regions that have a region landing page
 * (hubs, areas, lakes), ranked name prefix → word prefix → trigram, hubs before areas, then the
 * towns of `PlaceLookup::suggest()` (cantons dropped: they have no page), at most 8 in all.
 * A region is found by its name or by one of its `aliases`, and shown by its name (#93).
 * Folding goes through geo_fold / geo_fold_de / geo_search_key, as the place search does, so
 * "zuerich", "zurich" and "zürich" all find Zürich. A ZIP prefix suggests towns only.
 */
final readonly class WhereSuggestionQuery
{
    public const int LIMIT = 8;
    public const int REGIONS = 4;
    public const int MAX_INPUT = 100;

    private const string SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/D';

    public function __construct(
        private Connection $connection,
        private PlaceLookup $placeLookup,
    ) {
    }

    /**
     * @return list<WhereSuggestion>
     */
    public function suggest(string $q): array
    {
        $q = mb_substr(trim($q), 0, self::MAX_INPUT);
        // PlaceLookup's guard: a fold without letters or digits is empty, and LIKE '' || '%'
        // would match everything. The SQL guards the folded value too.
        if (1 !== preg_match('/[\p{L}\p{N}]/u', $q)) {
            return [];
        }

        $suggestions = 1 === preg_match('/^\d{1,4}$/', $q) ? [] : $this->regions($q);

        foreach ($this->placeLookup->suggest($q) as $place) {
            if (\count($suggestions) >= self::LIMIT) {
                break;
            }
            if (PlaceType::Town !== $place->type) {
                continue;
            }
            \assert(null !== $place->townId && null !== $place->name && null !== $place->zip);
            $suggestions[] = WhereSuggestion::town($place->townId, $place->name, $place->zip);
        }

        return $suggestions;
    }

    public function first(string $q): ?WhereSuggestion
    {
        return $this->suggest($q)[0] ?? null;
    }

    /**
     * Reads back a submitted `ort` value: `region:<slug>` or `town:<uuid>`; anything else is null.
     */
    public function byValue(string $value): ?WhereSuggestion
    {
        if (str_starts_with($value, 'region:')) {
            $slug = substr($value, \strlen('region:'));

            return 1 === preg_match(self::SLUG_PATTERN, $slug) ? $this->regionBySlug($slug) : null;
        }

        if (str_starts_with($value, 'town:')) {
            $id = substr($value, \strlen('town:'));
            // A non-UUID must never reach the uuid column (Postgres would answer 22P02).
            if (!Uuid::isValid($id)) {
                return null;
            }

            $row = $this->connection->fetchAssociative('SELECT id, name, zip FROM towns WHERE id = :id', ['id' => $id]);
            if (false === $row) {
                return null;
            }
            \assert(\is_string($row['id']) && \is_string($row['name']) && \is_string($row['zip']));

            return WhereSuggestion::town($row['id'], $row['name'], $row['zip']);
        }

        return null;
    }

    /**
     * @return list<WhereSuggestion>
     */
    private function regions(string $q): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                WITH q AS (SELECT geo_fold_de(:q) AS de, geo_fold(:q) AS plain)
                SELECT slug, page_slug, name, is_lake
                FROM (
                    SELECT DISTINCT ON (r.id) r.id, r.slug, r.name, r.type, r.is_lake, l.slug AS page_slug,
                        CASE
                            WHEN geo_fold_de(n.name) LIKE q.de || '%' OR geo_fold(n.name) LIKE q.plain || '%' THEN 0
                            WHEN geo_search_key(n.name) LIKE '% ' || q.de || '%' OR geo_search_key(n.name) LIKE '% ' || q.plain || '%' THEN 1
                            ELSE 2
                        END AS rank
                    FROM regions r
                    JOIN landing_pages l ON l.region_id = r.id AND l.type = 'region'
                    CROSS JOIN LATERAL (SELECT r.name UNION ALL SELECT jsonb_array_elements_text(r.aliases)) AS n (name)
                    CROSS JOIN q
                    WHERE q.de <> ''
                      AND (geo_fold_de(n.name) LIKE q.de || '%'
                        OR geo_fold(n.name) LIKE q.plain || '%'
                        OR geo_search_key(n.name) LIKE '% ' || q.de || '%'
                        OR geo_search_key(n.name) LIKE '% ' || q.plain || '%'
                        OR q.de <% geo_search_key(n.name))
                    ORDER BY r.id, rank, l.slug
                ) matches
                ORDER BY rank, CASE type WHEN 'hub' THEN 0 ELSE 1 END, name
                LIMIT :limit
                SQL,
            ['q' => $q, 'limit' => self::REGIONS],
        );

        return array_map(self::region(...), $rows);
    }

    private function regionBySlug(string $slug): ?WhereSuggestion
    {
        $row = $this->connection->fetchAssociative(
            <<<'SQL'
                SELECT r.slug, l.slug AS page_slug, r.name, r.is_lake
                FROM regions r
                JOIN landing_pages l ON l.region_id = r.id AND l.type = 'region'
                WHERE r.slug = :slug
                ORDER BY l.slug
                LIMIT 1
                SQL,
            ['slug' => $slug],
        );

        return false === $row ? null : self::region($row);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function region(array $row): WhereSuggestion
    {
        \assert(\is_string($row['slug']) && \is_string($row['page_slug']) && \is_string($row['name']) && \is_bool($row['is_lake']));

        return WhereSuggestion::region($row['slug'], $row['page_slug'], $row['name'], $row['is_lake']);
    }
}
