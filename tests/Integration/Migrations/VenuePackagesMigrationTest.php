<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The second #65 migration, run down and up inside the test's transaction (Postgres DDL is transactional, so the
 * rollback in tearDown() puts app_test back on the head schema). The test first runs the migration's down() to get
 * the schema of part 1 (tier and package side by side), then writes the rows by SQL, because the mapping no longer
 * knows the tier: the shape production has before the deploy.
 */
final class VenuePackagesMigrationTest extends KernelTestCase
{
    /**
     * Migrations are loaded by path, not autoloaded, so the class is named from the file and
     * stays out of PHPStan's sight.
     */
    private const MIGRATION_FILE = 'migrations/Version20261213035357.php';

    private const RUNBOOK = 'Nothing was changed. See docs/operations.md § Packages (#65).';

    private const TIERS = ['beliebte_location', 'empfehlung', 'top_premium', 'premium', 'basic'];

    private Connection $connection;
    private EntityManagerInterface $em;

    /** @var list<string> */
    private array $logLines = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();

        // The counts below are exact, so the test starts without deals, venues and audit rows.
        $this->connection->executeStatement('DELETE FROM crm_deals');
        $this->connection->executeStatement('DELETE FROM crm_companies');
        $this->connection->executeStatement('DELETE FROM venues');
        $this->connection->executeStatement('DELETE FROM admin_audit_log');
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_up_copies_the_awards_and_the_deal_packages_and_logs_the_counts(): void
    {
        $this->prodShape();
        $this->connection->executeStatement("UPDATE venues SET updated_at = '2026-01-01 00:00:00+00'");

        $this->migrate('up', $this->logger());

        // An award tier becomes the award; every venue keeps its package, Gratis unless one was set already (P3).
        self::assertSame([
            'basic' => ['free', null],
            'beliebte_location' => ['free', 'beliebte_location'],
            'empfehlung' => ['free', 'empfehlung'],
            'kept' => ['standard', 'beliebte_location'],
            'premium' => ['free', null],
            'top_premium' => ['free', null],
        ], $this->venues());
        // premium and top_premium sell Premium; the other tiers sell nothing; a package already set stays.
        self::assertSame([
            'basic' => null,
            'beliebte_location' => null,
            'empfehlung' => null,
            'kept' => 'standard',
            'none' => null,
            'premium' => 'premium',
            'top_premium' => 'premium',
        ], $this->deals());
        self::assertSame([], $this->legacyColumns());
        self::assertSame(0, $this->intOf("SELECT count(*) FROM pg_constraint WHERE conname IN ('chk_venues_tier', 'chk_crm_deals_tier')"));
        // No venue looks edited, and the audit rows stay.
        self::assertSame(0, $this->intOf("SELECT count(*) FROM venues WHERE updated_at <> '2026-01-01 00:00:00+00'"));
        self::assertSame(4, $this->intOf('SELECT count(*) FROM admin_audit_log'));

        self::assertSame([
            '#65 pre: V1 venues = 6',
            '#65 pre: V2 venues with tier beliebte_location = 1',
            '#65 pre: V3 venues with tier empfehlung = 2',
            '#65 pre: V4 venues with tier top_premium = 1',
            '#65 pre: V5 venues with tier premium = 1',
            '#65 pre: V6 venues with tier basic = 1',
            '#65 pre: V7 venues whose tier is an award = 3',
            '#65 pre: V8 venues with tier premium or top_premium, which become Gratis = 2',
            '#65 pre: C1 deals with a tier = 6',
            '#65 pre: C2 deals with tier premium or top_premium, which sell Premium = 3',
            '#65 pre: C3 deals with another tier, left without a package = 3',
            '#65 pre: A1 audit rows of a tier change = 2',
        ], $this->logLines);
    }

    public function test_a_postcondition_failure_rolls_back(): void
    {
        $this->prodShape();
        $migration = $this->migration();
        $migration->up(new Schema());
        $queries = $migration->getSql();

        $message = $this->failing(function () use ($queries): void {
            // The two copies run, then a writer slips past them: the postconditions must see it.
            foreach (\array_slice($queries, 0, 2) as $query) {
                $this->connection->executeStatement($query->getStatement());
            }
            $this->connection->executeStatement("INSERT INTO venues (id, name, tier, status, capacity_max) VALUES (gen_random_uuid(), 'late', 'empfehlung', 'published', 10)");
            $this->connection->executeStatement("INSERT INTO crm_deals (id, name, company_id, stage_code, tier) SELECT gen_random_uuid(), 'late', id, 'new', 'top_premium' FROM crm_companies");
            foreach (\array_slice($queries, 2) as $query) {
                $this->connection->executeStatement($query->getStatement());
            }
        });

        self::assertStringContainsString('#65 postcondition failed: ', $message);
        self::assertStringContainsString('P-award: expected 0, got 1 (venues whose tier is an award without an award)', $message);
        self::assertStringContainsString('P-package: expected 0, got 1 (deals with tier premium or top_premium without a package)', $message);
        self::assertStringContainsString(self::RUNBOOK, $message);
        // Nothing was changed: the tier is still there and no award was copied.
        self::assertCount(4, $this->legacyColumns());
        self::assertSame(1, $this->intOf('SELECT count(*) FROM venues WHERE award IS NOT NULL'));
    }

    public function test_down_restores_the_tier_from_the_award_and_the_package(): void
    {
        $this->prodShape();
        $this->migrate('up');
        // Set after the deploy, as staff would: a Premium venue without an award.
        $this->connection->executeStatement("UPDATE venues SET package = 'premium' WHERE name = 'premium'");

        $this->migrate('down');

        self::assertSame([
            'basic' => ['basic', 5],
            'beliebte_location' => ['beliebte_location', 1],
            'empfehlung' => ['empfehlung', 2],
            // The award wins over the package.
            'kept' => ['beliebte_location', 1],
            'premium' => ['premium', 4],
            // top_premium does not come back.
            'top_premium' => ['basic', 5],
        ], $this->tiers());
        self::assertSame([
            'basic' => null,
            'beliebte_location' => null,
            'empfehlung' => null,
            'kept' => 'basic',
            'none' => null,
            'premium' => 'premium',
            'top_premium' => 'premium',
        ], $this->connection->fetchAllKeyValue('SELECT name, tier FROM crm_deals ORDER BY name'));
        self::assertSame(0, $this->intOf('SELECT count(*) FROM venues WHERE awaits_first_publish'));

        // The columns as Version20261030114442, Version20261031232837 and Version20261102070544 defined them.
        self::assertSame([
            'crm_deals.tier' => ['YES', 'NULL::character varying', 'NEVER'],
            'venues.awaits_first_publish' => ['NO', 'false', 'NEVER'],
            'venues.tier' => ['NO', null, 'NEVER'],
            'venues.tier_rank' => ['NO', null, 'ALWAYS'],
        ], $this->legacyColumns());
        $tierList = "CHECK (((tier)::text = ANY ((ARRAY['beliebte_location'::character varying, 'empfehlung'::character varying, 'top_premium'::character varying, 'premium'::character varying, 'basic'::character varying])::text[])))";
        self::assertSame($tierList, $this->connection->fetchOne("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = 'chk_venues_tier'"));
        self::assertSame($tierList, $this->connection->fetchOne("SELECT pg_get_constraintdef(oid) FROM pg_constraint WHERE conname = 'chk_crm_deals_tier'"));
        $this->assertRefused('chk_crm_deals_tier', "UPDATE crm_deals SET tier = 'gold'");
        $this->assertRefused('tier_rank', "INSERT INTO venues (id, name, tier, status, capacity_max) VALUES (gen_random_uuid(), 'neu', 'gold', 'published', 10)");
        $this->assertRefused('"tier"', "INSERT INTO venues (id, name, status, capacity_max) VALUES (gen_random_uuid(), 'neu', 'published', 10)");
    }

    public function test_up_after_down_gives_the_same_packages_and_awards(): void
    {
        $this->prodShape();
        $this->migrate('up');
        $venues = $this->venues();
        $deals = $this->deals();
        $this->migrate('down');

        $this->migrate('up');

        self::assertSame($venues, $this->venues());
        self::assertSame($deals, $this->deals());
        self::assertSame([], $this->legacyColumns());
    }

    /** Writers committing during an unattended deploy must wait, not slip a tier past the copy. */
    public function test_up_locks_the_tables_of_the_copy_against_writers_before_it_reads(): void
    {
        $this->migrate('down');
        $migration = $this->migration();
        $migration->up(new Schema());

        /** @var list<string> $expected */
        $expected = \constant($migration::class.'::LOCKED');
        self::assertSame(['venues', 'crm_deals'], $expected);
        $held = $this->connection->fetchFirstColumn(
            "SELECT c.relname FROM pg_locks l JOIN pg_class c ON c.oid = l.relation WHERE l.pid = pg_backend_pid() AND l.mode = 'ShareRowExclusiveLock' AND l.granted",
        );
        self::assertSame([], array_values(array_diff($expected, $held)));
        self::assertSame('15s', $this->connection->fetchOne('SHOW lock_timeout'));
    }

    /**
     * Production's shape in small, on the schema of part 1: one venue per tier plus one that the new code gave a
     * package and an award already; one deal per tier, one without a tier and one with a package already; two audit
     * rows of a tier change and two others.
     */
    private function prodShape(): void
    {
        $this->migrate('down');

        foreach (self::TIERS as $tier) {
            $this->connection->executeStatement(
                "INSERT INTO venues (id, name, tier, status, capacity_max, awaits_first_publish) VALUES (gen_random_uuid(), ?, ?, 'published', 100, ?)",
                [$tier, $tier, 'premium' === $tier ? 'true' : 'false'],
            );
        }
        $this->connection->executeStatement("INSERT INTO venues (id, name, tier, status, capacity_max, package, award) VALUES (gen_random_uuid(), 'kept', 'empfehlung', 'published', 100, 'standard', 'beliebte_location')");

        $this->connection->executeStatement("INSERT INTO crm_companies (id, name, origin) VALUES (gen_random_uuid(), 'Testhaus AG', 'manual')");
        foreach ([...self::TIERS, null] as $tier) {
            $this->connection->executeStatement(
                "INSERT INTO crm_deals (id, name, company_id, stage_code, tier) SELECT gen_random_uuid(), ?, id, 'new', ? FROM crm_companies",
                [$tier ?? 'none', $tier],
            );
        }
        $this->connection->executeStatement("INSERT INTO crm_deals (id, name, company_id, stage_code, tier, package) SELECT gen_random_uuid(), 'kept', id, 'new', 'premium', 'standard' FROM crm_companies");

        foreach ([
            ['App\Venues\Command\ChangeVenueTier', '{"tier": "premium"}'],
            ['App\Venues\Command\ChangeVenueBasics', '{"changed": ["name", "tier"], "tier": "basic"}'],
            ['App\Venues\Command\ChangeVenueBasics', '{"changed": ["name"]}'],
            ['App\Venues\Command\ChangeVenuePackage', '{"changed": ["package", "award"]}'],
        ] as [$command, $changes]) {
            $this->connection->executeStatement(
                "INSERT INTO admin_audit_log (id, actor_type, command, subject_type, subject_id, changes) VALUES (gen_random_uuid(), 'console', ?, 'venue', '1', ?::jsonb)",
                [$command, $changes],
            );
        }
    }

    /**
     * @return array<string, array{string, ?string}> venue name => [package, award]
     */
    private function venues(): array
    {
        $venues = [];
        foreach ($this->connection->fetchAllAssociative('SELECT name, package, award FROM venues ORDER BY name') as $row) {
            $venues[(string) $row['name']] = [(string) $row['package'], null === $row['award'] ? null : (string) $row['award']];
        }

        return $venues;
    }

    /**
     * @return array<string, ?string> deal name => package
     */
    private function deals(): array
    {
        /** @var array<string, ?string> $deals */
        $deals = $this->connection->fetchAllKeyValue('SELECT name, package FROM crm_deals ORDER BY name');

        return $deals;
    }

    /**
     * @return array<string, array{string, int}> venue name => [tier, tier_rank]
     */
    private function tiers(): array
    {
        $tiers = [];
        foreach ($this->connection->fetchAllAssociative('SELECT name, tier, tier_rank FROM venues ORDER BY name') as $row) {
            $tiers[(string) $row['name']] = [(string) $row['tier'], (int) $row['tier_rank']];
        }

        return $tiers;
    }

    /**
     * @return array<string, array{string, ?string, string}> `<table>.<column>` => [is_nullable, default, is_generated]
     *                                                       of the legacy columns still in the schema
     */
    private function legacyColumns(): array
    {
        $columns = [];
        foreach ($this->connection->fetchAllAssociative(<<<'SQL'
            SELECT table_name || '.' || column_name AS name, is_nullable, column_default, is_generated
            FROM information_schema.columns
            WHERE table_schema = current_schema()
              AND ((table_name = 'venues' AND column_name IN ('tier', 'tier_rank', 'awaits_first_publish')) OR (table_name = 'crm_deals' AND column_name = 'tier'))
            ORDER BY name
            SQL) as $row) {
            $default = $row['column_default'];
            $columns[(string) $row['name']] = [(string) $row['is_nullable'], null === $default ? null : (string) $default, (string) $row['is_generated']];
        }

        return $columns;
    }

    private function assertRefused(string $constraint, string $sql): void
    {
        self::assertStringContainsString($constraint, $this->failing(fn () => $this->connection->executeStatement($sql)));
    }

    private function migrate(string $direction, ?LoggerInterface $logger = null): void
    {
        $migration = $this->migration($logger);
        'up' === $direction ? $migration->up(new Schema()) : $migration->down(new Schema());
        $this->execute($migration);
    }

    /** A fresh instance per direction: addSql() accumulates. */
    private function migration(?LoggerInterface $logger = null): AbstractMigration
    {
        $file = \dirname(__DIR__, 3).'/'.self::MIGRATION_FILE;
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, $logger ?? new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);

        return $migration;
    }

    private function execute(AbstractMigration $migration): void
    {
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }

    /**
     * A failing statement aborts the whole Postgres transaction, so it runs inside a savepoint the test rolls back
     * to; the outer transaction stays usable.
     */
    private function failing(callable $statements): string
    {
        $this->connection->createSavepoint('m65');
        try {
            $statements();
        } catch (DbalException $e) {
            $this->connection->rollbackSavepoint('m65');

            return $e->getMessage();
        }

        self::fail('The statements ran through, an abort was expected.');
    }

    private function intOf(string $sql): int
    {
        return (int) $this->connection->fetchOne($sql);
    }

    /**
     * Collects the migration's write() lines in $this->logLines.
     */
    private function logger(): LoggerInterface
    {
        return new class(function (string $line): void {
            $this->logLines[] = $line;
        }) extends AbstractLogger {
            public function __construct(private readonly \Closure $sink)
            {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                ($this->sink)((string) $message);
            }
        };
    }
}
