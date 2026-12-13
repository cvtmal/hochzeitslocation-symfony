<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The second #66 migration, run up inside the test's transaction (the rollback in tearDown() puts app_test back).
 * app_test is at head, so its `landing.%` rows are gone already; the test writes v1's rows by hand: the shape
 * production has before the deploy.
 */
final class LandingTextsMigrationTest extends KernelTestCase
{
    /**
     * Migrations are loaded by path, not autoloaded, so the class is named from the file and
     * stays out of PHPStan's sight.
     */
    private const MIGRATION_FILE = 'migrations/Version20261213024154.php';

    private const TOWN_ID = '019a0000-0000-7000-8000-000000000001';

    private const RUNBOOK = 'Nothing was changed. See docs/operations.md "Landing pages (#66)".';

    private Connection $connection;

    /** @var list<string> */
    private array $logLines = [];

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        // The counts below are exact, so the test starts without texts.
        $this->connection->executeStatement('DELETE FROM content_blocks');
        $this->connection->executeStatement('UPDATE landing_pages SET intro = NULL, title = NULL, meta_description = NULL');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_up_carries_the_texts_of_a_one_canton_region_and_a_kind_with_a_page_and_deletes_the_rest(): void
    {
        $this->prodShape();

        $this->migrate($this->logger());

        self::assertSame(['intro' => 'Heiraten in Zürich.', 'title' => 'Zürich', 'meta_description' => 'Locations in Zürich.'], $this->textsOf('zuerich'));
        self::assertSame(['intro' => 'Schlösser.', 'title' => 'Schloss', 'meta_description' => null], $this->textsOf('schloss'));
        // sg is one canton of a larger rule, hotel has no kind page: nothing lands anywhere else.
        self::assertSame(5, $this->intOf('SELECT count(intro) + count(title) + count(meta_description) FROM landing_pages'));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.%'"));
        self::assertSame([['listing.intro', 'de', 'Die Liste.']], $this->connection->fetchAllNumeric('SELECT key, locale, body_markdown FROM content_blocks'));

        self::assertSame([
            '#66 pre: G1 carried texts longer than their column = 0',
            '#66 pre: R1 landing.canton.% = 6 rows, 3 carried',
            '#66 pre: R2 landing.kind.% = 4 rows, 2 carried',
            '#66 pre: R3 landing.town.% = 1 rows, 0 carried',
            '#66 pre: R4 landing.building.% = 1 rows, 0 carried',
            '#66 pre: R5 other rows under landing.% = 1 rows, 0 carried',
        ], $this->logLines);
    }

    public function test_up_never_overwrites_a_text_a_page_has_already(): void
    {
        $this->prodShape();
        $this->connection->executeStatement("UPDATE landing_pages SET title = 'Neu' WHERE slug = 'zuerich'");

        $this->migrate();

        self::assertSame(['intro' => 'Heiraten in Zürich.', 'title' => 'Neu', 'meta_description' => 'Locations in Zürich.'], $this->textsOf('zuerich'));
        self::assertSame(0, $this->intOf("SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.%'"));
    }

    public function test_up_aborts_on_g1_a_text_longer_than_its_column(): void
    {
        $this->prodShape();
        $this->connection->executeStatement("UPDATE content_blocks SET body_markdown = repeat('x', 121) WHERE key = 'landing.canton.zh.title'");

        $message = $this->failing(fn () => $this->migrate());

        self::assertStringContainsString('#66 precondition failed: G1 = 1 (carried texts longer than their column)', $message);
        self::assertStringContainsString(self::RUNBOOK, $message);
        $this->assertOldShapeIntact();
    }

    public function test_a_postcondition_failure_rolls_back(): void
    {
        $this->prodShape();
        $migration = $this->migration();
        $migration->up(new Schema());
        $this->connection->executeStatement("INSERT INTO content_blocks (key, locale, body_markdown) VALUES ('footer.note', 'de', 'Neu.')");

        $message = $this->failing(fn () => $this->execute($migration));

        self::assertStringContainsString('#66 postcondition failed: ', $message);
        self::assertStringContainsString('P-kept: expected 1, got 2', $message);
        self::assertStringContainsString(self::RUNBOOK, $message);
        $this->assertOldShapeIntact();
    }

    public function test_down_changes_nothing(): void
    {
        $this->prodShape();
        $this->migrate();
        $migration = $this->migration();

        $migration->down(new Schema());

        self::assertSame([], $migration->getSql());
    }

    /** Writers committing during an unattended deploy must wait, not move the counts the postconditions compare. */
    public function test_up_locks_the_tables_of_the_move_against_writers_before_it_reads(): void
    {
        $migration = $this->migration();
        $migration->up(new Schema());

        /** @var list<string> $expected */
        $expected = \constant($migration::class.'::LOCKED');
        self::assertSame(['content_blocks', 'landing_pages'], $expected);
        $held = $this->connection->fetchFirstColumn(
            "SELECT c.relname FROM pg_locks l JOIN pg_class c ON c.oid = l.relation WHERE l.pid = pg_backend_pid() AND l.mode = 'ShareRowExclusiveLock' AND l.granted",
        );
        self::assertSame([], array_values(array_diff($expected, $held)));
        self::assertSame('15s', $this->connection->fetchOne('SHOW lock_timeout'));
    }

    /**
     * v1's rows in small: a canton whose region is exactly that canton (zh), one that is part of a larger rule
     * (sg), a French row and an unknown field of zh, a town, a kind with a page (castle, two fields), one without
     * (hotel), a blank body, a building row and another `landing.` row; and one block outside `landing.`.
     */
    private function prodShape(): void
    {
        $rows = [
            ['landing.canton.zh.intro', 'de', "  Heiraten in Zürich.\n"],
            ['landing.canton.zh.title', 'de', 'Zürich'],
            ['landing.canton.zh.description', 'de', 'Locations in Zürich.'],
            ['landing.canton.zh.intro', 'fr', 'Se marier à Zurich.'],
            ['landing.canton.zh.summary', 'de', 'Kein Feld.'],
            ['landing.canton.sg.intro', 'de', 'St. Gallen.'],
            ['landing.town.'.self::TOWN_ID.'.intro', 'de', 'Ein Ort.'],
            ['landing.kind.castle.intro', 'de', 'Schlösser.'],
            ['landing.kind.castle.title', 'de', 'Schloss'],
            ['landing.kind.castle.description', 'de', "\n"],
            ['landing.kind.hotel.intro', 'de', 'Hotels.'],
            ['landing.building.castle.intro', 'de', 'Alt.'],
            ['landing.home.intro', 'de', 'Anderes.'],
            ['listing.intro', 'de', 'Die Liste.'],
        ];
        foreach ($rows as [$key, $locale, $body]) {
            $this->connection->executeStatement('INSERT INTO content_blocks (key, locale, body_markdown) VALUES (?, ?, ?)', [$key, $locale, $body]);
        }
    }

    private function assertOldShapeIntact(): void
    {
        self::assertSame(13, $this->intOf("SELECT count(*) FROM content_blocks WHERE key LIKE 'landing.%'"));
        self::assertSame(0, $this->intOf('SELECT count(intro) + count(title) + count(meta_description) FROM landing_pages'));
    }

    /**
     * @return array<string, ?string>
     */
    private function textsOf(string $slug): array
    {
        $row = $this->connection->fetchAssociative('SELECT intro, title, meta_description FROM landing_pages WHERE slug = ?', [$slug]);
        self::assertIsArray($row);

        /* @var array<string, ?string> $row */
        return $row;
    }

    private function migrate(?LoggerInterface $logger = null): void
    {
        $migration = $this->migration($logger);
        $migration->up(new Schema());
        $this->execute($migration);
    }

    /** A fresh instance per run: addSql() accumulates. */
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
        $this->connection->createSavepoint('m66');
        try {
            $statements();
        } catch (DbalException $e) {
            $this->connection->rollbackSavepoint('m66');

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
