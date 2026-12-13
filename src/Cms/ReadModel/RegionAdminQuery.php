<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Geo\ReadModel\RegionOption;
use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionType;
use App\Venues\ValueObject\VenueRegionSource;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The back office's regions (#76): the list in tree order, one region for the editor, the
 * venues it holds and the regions it may hang below.
 */
final class RegionAdminQuery
{
    /**
     * Tree order: the regions without parent (hubs first, then by name), each followed by its
     * children, by name. The handler refuses a parent loop; the depth cap only guards the query.
     */
    private const string LIST_SQL = <<<'SQL'
        WITH RECURSIVE tree AS (
            SELECT r.id, 0 AS depth, ARRAY[CASE r.type WHEN 'hub' THEN '0' ELSE '1' END, r.name::text, r.slug::text] AS path
            FROM regions r
            WHERE r.parent_id IS NULL
            UNION ALL
            SELECT c.id, t.depth + 1, t.path || ARRAY['', c.name::text, c.slug::text]
            FROM regions c
            JOIN tree t ON c.parent_id = t.id
            WHERE t.depth < 20
        )
        SELECT r.id, r.slug, r.name, r.type, p.name AS parent_name, t.depth, r.is_lake, r.stated, r.updated_at,
               (SELECT count(*) FROM venue_regions vr WHERE vr.region_id = r.id) AS venue_count,
               (SELECT lp.id FROM landing_pages lp WHERE lp.type = 'region' AND lp.region_id = r.id ORDER BY lp.slug LIMIT 1) AS landing_page_id
        FROM tree t
        JOIN regions r ON r.id = t.id
        LEFT JOIN regions p ON p.id = r.parent_id
        ORDER BY t.path
        SQL;

    private const string EDIT_SQL = <<<'SQL'
        SELECT r.id, r.slug, r.name, r.type, r.parent_id, r.main_keyword, r.is_lake, r.stated, r.rule, r.updated_at,
               (SELECT lp.id FROM landing_pages lp WHERE lp.type = 'region' AND lp.region_id = r.id ORDER BY lp.slug LIMIT 1) AS landing_page_id
        FROM regions r
        WHERE r.id = :id
        SQL;

    /** The venue name is a proper noun and stays on `venues` (no translation row). */
    private const string VENUES_SQL = <<<'SQL'
        SELECT v.number, v.name, vr.source, vr.is_primary
        FROM venue_regions vr
        JOIN venues v ON v.id = vr.venue_id
        WHERE vr.region_id = :id
        ORDER BY v.name, v.number
        SQL;

    /** Every region but the given one and the regions below it, which would make a loop. */
    private const string PARENT_CHOICES_SQL = <<<'SQL'
        WITH RECURSIVE below AS (
            SELECT r.id, 0 AS depth FROM regions r WHERE r.id = :id
            UNION ALL
            SELECT c.id, b.depth + 1 FROM regions c JOIN below b ON c.parent_id = b.id WHERE b.depth < 20
        )
        SELECT r.id, r.slug, r.name
        FROM regions r
        WHERE r.id NOT IN (SELECT id FROM below)
        ORDER BY r.name, r.slug
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<RegionAdminRow>
     */
    public function list(): array
    {
        return array_map(
            static fn (array $row): RegionAdminRow => new RegionAdminRow(
                self::string($row['id']),
                self::string($row['slug']),
                self::string($row['name']),
                RegionType::from(self::string($row['type'])),
                self::nullableString($row['parent_name']),
                self::int($row['depth']),
                (bool) $row['is_lake'],
                (bool) $row['stated'],
                self::int($row['venue_count']),
                self::nullableString($row['landing_page_id']),
                new \DateTimeImmutable(self::string($row['updated_at'])),
            ),
            $this->connection->fetchAllAssociative(self::LIST_SQL),
        );
    }

    /**
     * Null for an unknown id, and for one that is no UUID (Postgres would refuse it).
     */
    public function byId(string $id): ?RegionEdit
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::EDIT_SQL, ['id' => $id]);
        if (false === $row) {
            return null;
        }
        $rule = \is_string($row['rule']) ? json_decode($row['rule'], true, flags: \JSON_THROW_ON_ERROR) : null;

        return new RegionEdit(
            self::string($row['id']),
            self::string($row['slug']),
            self::string($row['name']),
            RegionType::from(self::string($row['type'])),
            self::nullableString($row['parent_id']),
            self::string($row['main_keyword']),
            (bool) $row['is_lake'],
            (bool) $row['stated'],
            RegionRule::fromArray(\is_array($rule) ? $rule : []),
            self::nullableString($row['landing_page_id']),
            new \DateTimeImmutable(self::string($row['updated_at'])),
        );
    }

    /**
     * The venues of a region by name; none for an id that is no UUID.
     *
     * @return list<RegionVenue>
     */
    public function venues(string $regionId): array
    {
        if (!Uuid::isValid($regionId)) {
            return [];
        }

        return array_map(
            static fn (array $row): RegionVenue => new RegionVenue(
                self::int($row['number']),
                self::string($row['name']),
                VenueRegionSource::from(self::string($row['source'])),
                (bool) $row['is_primary'],
            ),
            $this->connection->fetchAllAssociative(self::VENUES_SQL, ['id' => $regionId]),
        );
    }

    /**
     * The regions a region may hang below, by name: all of them for a new region (`null`),
     * else all but the region itself and the regions below it.
     *
     * @return list<RegionOption>
     */
    public function parentChoices(?string $exceptId): array
    {
        $exceptId = null !== $exceptId && Uuid::isValid($exceptId) ? $exceptId : null;

        return array_map(
            static fn (array $row): RegionOption => new RegionOption(self::string($row['id']), self::string($row['slug']), self::string($row['name'])),
            $this->connection->fetchAllAssociative(self::PARENT_CHOICES_SQL, ['id' => $exceptId]),
        );
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function nullableString(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    private static function int(mixed $value): int
    {
        return is_numeric($value) ? (int) $value : 0;
    }
}
