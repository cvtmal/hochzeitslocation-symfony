<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\Routing\ReservedPaths;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * The landing pages the migration seeds (#66) against data/landing/seed.json, the file its
 * rows were printed from.
 */
final class LandingPageSeedTest extends KernelTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
    }

    public function test_the_migrated_pages_equal_the_seed_file(): void
    {
        $seed = $this->seed();
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT l.slug, l.name, l.type, r.slug AS region, p.slug AS parent, l.main_keyword, l.criteria::text AS criteria
            FROM landing_pages l
            LEFT JOIN regions r ON r.id = l.region_id
            LEFT JOIN landing_pages p ON p.id = l.parent_id
            ORDER BY l.slug
            SQL);

        $migrated = [];
        foreach ($rows as $row) {
            self::assertIsString($row['slug']);
            self::assertIsString($row['criteria']);
            $row['criteria'] = json_decode($row['criteria'], true, flags: \JSON_THROW_ON_ERROR);
            $migrated[$row['slug']] = $row;
        }

        $slugs = array_keys($seed);
        sort($slugs, \SORT_STRING);
        self::assertSame($slugs, array_keys($migrated));
        foreach ($seed as $slug => $page) {
            self::assertEquals($page, $migrated[$slug], $slug);
        }
    }

    public function test_the_check_figures(): void
    {
        $figures = $this->connection->fetchAssociative(<<<'SQL'
            SELECT
                count(*) AS pages,
                count(*) FILTER (WHERE type = 'region') AS region_pages,
                count(*) FILTER (WHERE type = 'kind') AS kind_pages,
                count(*) FILTER (WHERE type = 'modifier') AS modifier_pages,
                count(*) FILTER (WHERE type = 'combo') AS combo_pages,
                count(*) FILTER (WHERE parent_id IS NOT NULL) AS parents,
                count(*) FILTER (WHERE region_id IS NOT NULL) AS with_region,
                count(DISTINCT region_id) FILTER (WHERE type = 'region') AS regions_with_a_page,
                count(*) FILTER (WHERE indexable) AS indexable,
                count(*) FILTER (WHERE title IS NOT NULL OR meta_description IS NOT NULL OR h1 IS NOT NULL OR intro IS NOT NULL OR sections <> '[]' OR faq <> '[]') AS with_texts
            FROM landing_pages
            SQL);

        self::assertSame([
            'pages' => 52,
            'region_pages' => 37,
            'kind_pages' => 11,
            'modifier_pages' => 3,
            'combo_pages' => 1,
            'parents' => 27,
            'with_region' => 38,
            'regions_with_a_page' => 37,
            'indexable' => 52,
            'with_texts' => 0,
        ], $figures);
    }

    /**
     * A page's first segment is a path at the root of the site; a second segment is not.
     */
    public function test_no_first_slug_segment_is_reserved(): void
    {
        $reserved = self::getContainer()->get(ReservedPaths::class);
        self::assertInstanceOf(ReservedPaths::class, $reserved);

        foreach (array_keys($this->seed()) as $slug) {
            self::assertFalse($reserved->isReserved(explode('/', $slug)[0]), $slug);
        }
    }

    /**
     * The stored criteria are a canonical query of `/locations`: read by the search codec and
     * written back they are the same, so none holds a parameter or a value the listing would
     * drop or spell another way. Cms may not use Search, so SaveLandingPageHandler cannot
     * check this; the seed is checked here.
     */
    public function test_every_seeded_criteria_survive_the_search_codec(): void
    {
        $known = (new KnownTermsQuery($this->connection))->all();
        $rows = $this->connection->fetchAllKeyValue('SELECT slug, criteria::text FROM landing_pages ORDER BY slug');
        self::assertCount(52, $rows);

        $stored = 0;
        foreach ($rows as $slug => $json) {
            self::assertIsString($json);
            $criteria = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
            self::assertIsArray($criteria, (string) $slug);
            /** @var InputBag<string> $bag the shape Request::$query has */
            $bag = new InputBag($criteria);

            $query = SearchCriteria::fromQuery($bag, $known)->toQuery();

            // JSONB keeps its own key order, toQuery() has the codec's.
            ksort($criteria);
            ksort($query);
            self::assertSame($criteria, $query, (string) $slug);
            $stored += [] === $criteria ? 0 : 1;
        }
        self::assertSame(15, $stored, 'The 11 kind pages, the 3 modifier pages and the combination have criteria.');
    }

    /**
     * @return array<string, array<string, mixed>> the seed file's pages by slug
     */
    private function seed(): array
    {
        $json = file_get_contents(\dirname(__DIR__, 3).'/data/landing/seed.json');
        self::assertIsString($json);
        $seed = json_decode($json, true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($seed);
        self::assertIsArray($seed['pages'] ?? null);

        $pages = [];
        foreach ($seed['pages'] as $page) {
            self::assertIsArray($page);
            self::assertIsString($page['slug'] ?? null);
            $pages[$page['slug']] = $page;
        }
        self::assertCount(\count($seed['pages']), $pages, 'a slug is listed twice');

        return $pages;
    }
}
