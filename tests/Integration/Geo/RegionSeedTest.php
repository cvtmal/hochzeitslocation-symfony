<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

use App\Shared\Routing\ReservedPaths;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The regions the migration seeds (#60) against data/geo/regions/seed.json, the file its
 * rows were printed from, and against the towns dataset the rules point into.
 */
final class RegionSeedTest extends KernelTestCase
{
    use ImportsTownDataset;

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
    }

    public function test_the_migrated_regions_equal_the_seed_file(): void
    {
        $seed = $this->seed();
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT r.slug, r.name, r.type, p.slug AS parent, r.main_keyword, r.is_lake, r.stated, r.rule::text AS rule, r.aliases::text AS aliases
            FROM regions r
            LEFT JOIN regions p ON p.id = r.parent_id
            ORDER BY r.slug
            SQL);

        $migrated = [];
        foreach ($rows as $row) {
            self::assertIsString($row['slug']);
            self::assertIsString($row['rule']);
            self::assertIsString($row['aliases']);
            $row['rule'] = json_decode($row['rule'], true, flags: \JSON_THROW_ON_ERROR);
            $row['aliases'] = json_decode($row['aliases'], true, flags: \JSON_THROW_ON_ERROR);
            $migrated[$row['slug']] = $row;
        }

        $slugs = array_keys($seed);
        sort($slugs, \SORT_STRING);
        self::assertSame($slugs, array_keys($migrated));
        foreach ($seed as $slug => $region) {
            self::assertEquals($region, $migrated[$slug], $slug);
        }
    }

    public function test_every_seeded_municipality_number_is_in_the_towns_dataset(): void
    {
        $unknown = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT r.slug, m.number
            FROM regions r
            CROSS JOIN LATERAL jsonb_array_elements_text(r.rule -> 'municipalities') AS m (number)
            WHERE NOT EXISTS (SELECT 1 FROM towns t WHERE t.bfs_number = m.number::integer)
            ORDER BY r.slug, m.number::integer
            SQL);

        self::assertSame([], $unknown);
    }

    public function test_every_circle_centre_lies_within_two_km_of_a_town_of_its_label(): void
    {
        $astray = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT r.slug, c.circle ->> 'label' AS label
            FROM regions r
            CROSS JOIN LATERAL jsonb_array_elements(r.rule -> 'circles') AS c (circle)
            WHERE NOT EXISTS (
                SELECT 1
                FROM towns t
                WHERE t.name = c.circle ->> 'label'
                  AND earth_distance(
                      ll_to_earth((c.circle ->> 'lat')::double precision, (c.circle ->> 'lng')::double precision),
                      ll_to_earth(t.lat, t.lng)
                  ) <= 2000
            )
            ORDER BY r.slug, label
            SQL);

        self::assertSame([], $astray);
    }

    public function test_the_check_figures(): void
    {
        $figures = $this->connection->fetchAssociative(<<<'SQL'
            SELECT
                count(*) AS regions,
                count(*) FILTER (WHERE type = 'hub') AS hubs,
                count(*) FILTER (WHERE parent_id IS NOT NULL) AS parents,
                count(*) FILTER (WHERE stated) AS stated,
                count(*) FILTER (WHERE is_lake) AS lakes,
                sum(jsonb_array_length(rule -> 'circles'))::integer AS circles,
                sum(jsonb_array_length(rule -> 'municipalities'))::integer AS municipality_entries,
                (SELECT jsonb_array_length(rule -> 'municipalities') FROM regions WHERE slug = 'am-rhein') AS am_rhein
            FROM regions
            SQL);

        self::assertSame([
            'regions' => 38,
            'hubs' => 11,
            'parents' => 26,
            'stated' => 13,
            'lakes' => 7,
            'circles' => 13,
            'municipality_entries' => 476,
            'am_rhein' => 49,
        ], $figures);
    }

    public function test_no_seeded_slug_is_reserved(): void
    {
        $reserved = self::getContainer()->get(ReservedPaths::class);
        self::assertInstanceOf(ReservedPaths::class, $reserved);

        foreach (array_keys($this->seed()) as $slug) {
            self::assertFalse($reserved->isReserved($slug), $slug);
        }
    }

    /**
     * @return array<string, array<string, mixed>> the seed file's regions by slug
     */
    private function seed(): array
    {
        $json = file_get_contents(\dirname(__DIR__, 3).'/data/geo/regions/seed.json');
        self::assertIsString($json);
        $seed = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($seed);
        self::assertIsArray($seed['regions'] ?? null);

        $regions = [];
        foreach ($seed['regions'] as $region) {
            self::assertIsArray($region);
            self::assertIsString($region['slug'] ?? null);
            $regions[$region['slug']] = $region;
        }
        self::assertCount(\count($seed['regions']), $regions, 'a slug is listed twice');

        return $regions;
    }
}
