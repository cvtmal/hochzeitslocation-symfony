<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The constraints of landing_pages (#66), proven with raw SQL on the seeded rows inside a
 * rolled-back transaction. test_every_constraint_has_a_rejection_case() fails for a new
 * constraint without a case here.
 */
final class LandingPageSchemaTest extends KernelTestCase
{
    /**
     * Migrations are loaded by path, not autoloaded, so the class is named from the file and
     * stays out of PHPStan's sight.
     */
    private const MIGRATION_FILE = 'migrations/Version20261212234056.php';
    /** #76's landing_page_slug_history references landing_pages: down first, up last. */
    private const HISTORY_MIGRATION_FILE = 'migrations/Version20261213110957.php';

    private const UPDATE = 'UPDATE landing_pages SET %s WHERE slug = \'%s\'';

    private const INSERT_KIND = "INSERT INTO landing_pages (id, slug, name, type, criteria) VALUES (%s, '%s', 'Am Fluss', 'kind', '{\"setting\":[\"river\"]}')";

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejections(): iterable
    {
        yield 'an id twice' => ['pk_landing_pages', \sprintf(self::INSERT_KIND, "(SELECT id FROM landing_pages WHERE slug = 'schloss')", 'am-fluss')];
        yield 'a slug twice' => ['uk_landing_pages_slug', \sprintf(self::INSERT_KIND, 'uuidv7()', 'schloss')];
        yield 'an unknown type' => ['chk_landing_pages_type', \sprintf(self::UPDATE, "type = 'town'", 'schloss')];
        yield 'slug with a capital' => ['chk_landing_pages_slug', \sprintf(self::UPDATE, "slug = 'Schloss'", 'schloss')];
        yield 'slug with a leading slash' => ['chk_landing_pages_slug', \sprintf(self::UPDATE, "slug = '/schloss'", 'schloss')];
        yield 'slug with an empty second segment' => ['chk_landing_pages_slug', \sprintf(self::UPDATE, "slug = 'schloss/'", 'schloss')];
        yield 'slug with three segments' => ['chk_landing_pages_slug', \sprintf(self::UPDATE, "slug = 'zuerich/hochzeitssaal/gross'", 'zuerich/hochzeitssaal')];
        yield 'region page with criteria' => ['chk_landing_pages_shape', \sprintf(self::UPDATE, "criteria = '{\"kind\":[\"hall\"]}'", 'zuerich')];
        yield 'region page without a region' => ['chk_landing_pages_shape', \sprintf(self::UPDATE, 'region_id = NULL', 'zuerich')];
        yield 'kind page with a region' => ['chk_landing_pages_shape', \sprintf(self::UPDATE, "region_id = (SELECT id FROM regions WHERE slug = 'zuerich')", 'schloss')];
        yield 'kind page without criteria' => ['chk_landing_pages_shape', \sprintf(self::UPDATE, "criteria = '{}'", 'schloss')];
        yield 'modifier page without criteria' => ['chk_landing_pages_shape', \sprintf(self::UPDATE, "criteria = '{}'", 'guenstig')];
        yield 'combination without a region' => ['chk_landing_pages_shape', \sprintf(self::UPDATE, 'region_id = NULL', 'zuerich/hochzeitssaal')];
        yield 'combination without criteria' => ['chk_landing_pages_shape', \sprintf(self::UPDATE, "criteria = '{}'", 'zuerich/hochzeitssaal')];
        yield 'its own parent' => ['chk_landing_pages_parent', \sprintf(self::UPDATE, 'parent_id = id', 'schloss')];
        yield 'sections that are no list' => ['chk_landing_pages_sections', \sprintf(self::UPDATE, "sections = '{}'", 'schloss')];
        yield 'four sections' => ['chk_landing_pages_sections', \sprintf(self::UPDATE, "sections = '[{}, {}, {}, {}]'", 'schloss')];
        yield 'faq that is no list' => ['chk_landing_pages_faq', \sprintf(self::UPDATE, "faq = '{}'", 'schloss')];
        yield 'an unknown region' => ['fk_landing_pages_region_id', \sprintf(self::UPDATE, 'region_id = uuidv7()', 'zuerich')];
        yield 'deleting a region that has a page' => ['fk_landing_pages_region_id', "DELETE FROM regions WHERE slug = 'liechtenstein'"];
        yield 'an unknown parent' => ['fk_landing_pages_parent_id', \sprintf(self::UPDATE, 'parent_id = uuidv7()', 'schloss')];
        yield 'deleting a page that has children' => ['fk_landing_pages_parent_id', "DELETE FROM landing_pages WHERE slug = 'tessin'"];
    }

    #[DataProvider('rejections')]
    public function test_constraint_rejects(string $constraint, string $statement): void
    {
        try {
            $this->connection->executeStatement($statement);
            self::fail(\sprintf('The statement should violate %s.', $constraint));
        } catch (DriverException $exception) {
            self::assertStringContainsString('"'.$constraint.'"', $exception->getMessage());
        }
    }

    public function test_valid_values_are_accepted(): void
    {
        self::assertSame(1, (int) $this->connection->executeStatement(\sprintf(self::UPDATE, "sections = '[{}, {}, {}]', faq = '[{}]', title = 'Titel', meta_description = 'Text', h1 = 'Titel', intro = 'Text', indexable = FALSE", 'schloss')));
        self::assertSame(1, (int) $this->connection->executeStatement(\sprintf(self::UPDATE, "parent_id = (SELECT id FROM landing_pages WHERE slug = 'hochzeitssaal')", 'zuerich/hochzeitssaal')));
        self::assertSame(1, (int) $this->connection->executeStatement(<<<'SQL'
            INSERT INTO landing_pages (id, slug, name, type, region_id, criteria)
            SELECT uuidv7(), 'st-gallen/bauernhof-scheune', 'Scheune St. Gallen', 'combo', id, '{"kind":["farm_barn"]}'
            FROM regions WHERE slug = 'st-gallen'
            SQL));
    }

    public function test_the_defaults(): void
    {
        $this->connection->executeStatement(\sprintf(self::INSERT_KIND, 'uuidv7()', 'am-fluss'));
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO landing_pages (id, slug, name, type, region_id)
            SELECT uuidv7(), 'zuerich-stadt', 'Zürich Stadt', 'region', id FROM regions WHERE slug = 'zuerich'
            SQL);

        self::assertSame(
            ['indexable' => true, 'sections' => '[]', 'faq' => '[]', 'unset' => true, 'stamped' => true],
            $this->connection->fetchAssociative(<<<'SQL'
                SELECT
                    indexable,
                    sections::text AS sections,
                    faq::text AS faq,
                    (region_id IS NULL AND parent_id IS NULL AND main_keyword IS NULL AND title IS NULL AND meta_description IS NULL AND h1 IS NULL AND intro IS NULL) AS unset,
                    (created_at IS NOT NULL AND updated_at IS NOT NULL) AS stamped
                FROM landing_pages WHERE slug = 'am-fluss'
                SQL),
        );
        self::assertSame('{}', $this->connection->fetchOne("SELECT criteria::text FROM landing_pages WHERE slug = 'zuerich-stadt'"));
    }

    public function test_every_constraint_has_a_rejection_case(): void
    {
        $names = $this->connection->fetchFirstColumn(
            "SELECT conname FROM pg_constraint WHERE conrelid::regclass::text = 'landing_pages' AND contype IN ('c', 'u', 'f', 'p')",
        );
        $tested = array_values(array_unique(array_map(static fn (array $case): string => $case[0], iterator_to_array(self::rejections()))));

        self::assertNotEmpty($names);
        foreach ($names as $name) {
            self::assertContains($name, $tested, $name.' has no rejection case');
        }
        foreach ($tested as $name) {
            self::assertContains($name, $names, $name.' is not a constraint of this table');
        }
    }

    /**
     * Postgres DDL is transactional, so down() and up() run inside the test's transaction and
     * the rollback restores the table. up() seeds the pages again and passes its own guard.
     */
    public function test_down_reverses_up(): void
    {
        $this->runMigration('down', self::HISTORY_MIGRATION_FILE);
        $this->runMigration('down');
        self::assertNull($this->connection->fetchOne("SELECT to_regclass('landing_pages')"));

        $this->runMigration('up');
        $this->runMigration('up', self::HISTORY_MIGRATION_FILE);
        self::assertSame('landing_pages', $this->connection->fetchOne("SELECT to_regclass('landing_pages')::text"));
        self::assertSame(52, $this->connection->fetchOne('SELECT count(*) FROM landing_pages'));
    }

    private function runMigration(string $direction, string $migrationFile = self::MIGRATION_FILE): void
    {
        $file = \dirname(__DIR__, 3).'/'.$migrationFile;
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);
        'up' === $direction ? $migration->up(new Schema()) : $migration->down(new Schema());

        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement());
        }
    }
}
