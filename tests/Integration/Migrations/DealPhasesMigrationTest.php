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
 * The #115 migration, run down and up inside the test's transaction (Postgres DDL is transactional, so the rollback
 * in tearDown() puts app_test back on the head schema): deals in all six old phases, written by SQL.
 */
final class DealPhasesMigrationTest extends KernelTestCase
{
    /**
     * Migrations are loaded by path, not autoloaded, so the class is named from the file and
     * stays out of PHPStan's sight.
     */
    private const MIGRATION_FILE = 'migrations/Version20270101124750.php';

    private const CREATED_AT = '2026-03-01 08:00:00+00';
    private const CLOSED_AT = '2026-06-01 08:00:00+00';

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

        // The counts below are exact, so the test starts without activities, deals and Locations.
        $this->connection->executeStatement('DELETE FROM crm_activities');
        $this->connection->executeStatement('DELETE FROM crm_deals');
        $this->connection->executeStatement('DELETE FROM crm_companies');
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_up_leaves_five_phases_and_moves_the_negotiation_deals(): void
    {
        $this->oldShape();
        $activities = $this->intOf('SELECT count(*) FROM crm_activities');

        $this->migrate('up', $this->logger());

        self::assertSame(['new' => 1, 'contacted' => 2, 'offer' => 3, 'won' => 4, 'lost' => 5], $this->phases());
        // Each deal is named after the phase it was written in.
        self::assertSame([
            'contacted' => 'contacted',
            'lost' => 'lost',
            'negotiation' => 'offer',
            'new' => 'new',
            'offer' => 'offer',
            'won' => 'won',
        ], $this->connection->fetchAllKeyValue('SELECT name, stage_code FROM crm_deals ORDER BY name'));
        // No deal looks edited, and nobody is said to have moved one.
        self::assertSame(0, $this->intOf("SELECT count(*) FROM crm_deals WHERE updated_at <> '".self::CREATED_AT."'"));
        self::assertSame(['lost', 'won'], $this->connection->fetchFirstColumn("SELECT name FROM crm_deals WHERE closed_at = '".self::CLOSED_AT."' ORDER BY name"));
        self::assertSame(2, $this->intOf('SELECT count(closed_at) FROM crm_deals'));
        self::assertSame($activities, $this->intOf('SELECT count(*) FROM crm_activities'));
        self::assertSame([
            '#115 pre: new = 1',
            '#115 pre: contacted = 1',
            '#115 pre: offer = 1',
            '#115 pre: negotiation = 1',
            '#115 pre: won = 1',
            '#115 pre: lost = 1',
        ], $this->logLines);
    }

    public function test_up_fills_since_when_a_deal_is_in_its_phase(): void
    {
        $this->oldShape();

        $this->migrate('up');

        // The newest stage change where there is one, else the day the deal was created.
        self::assertSame([
            'contacted' => '2026-03-01 08:00',
            'lost' => '2026-03-01 08:00',
            'negotiation' => '2026-05-20 09:00',
            'new' => '2026-03-01 08:00',
            'offer' => '2026-03-01 08:00',
            'won' => '2026-05-20 09:00',
        ], $this->connection->fetchAllKeyValue("SELECT name, to_char(stage_entered_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') FROM crm_deals ORDER BY name"));
    }

    public function test_an_unknown_phase_stops_the_migration(): void
    {
        $this->oldShape();
        $this->connection->executeStatement("INSERT INTO crm_deal_stages (code, position, probability, is_won, is_lost) VALUES ('paused', 900, 0, FALSE, FALSE)");

        $message = $this->failing(fn () => $this->migrate('up', $this->logger()));

        self::assertStringContainsString('#115 precondition failed: unknown phase(s) paused. Nothing was changed.', $message);
        self::assertContains('#115 pre: negotiation = 1', $this->logLines);
        self::assertContains('#115 pre: paused = 0', $this->logLines);
        self::assertSame(1, $this->intOf("SELECT count(*) FROM crm_deals WHERE stage_code = 'negotiation'"));
        self::assertFalse($this->hasColumn());
    }

    public function test_down_brings_the_sixth_phase_back(): void
    {
        $this->oldShape();
        $this->migrate('up');

        $this->migrate('down');

        self::assertSame(['new' => 1, 'contacted' => 2, 'offer' => 3, 'negotiation' => 4, 'won' => 5, 'lost' => 6], $this->phases());
        self::assertSame(75, $this->intOf("SELECT probability FROM crm_deal_stages WHERE code = 'negotiation'"));
        self::assertFalse($this->hasColumn());
        self::assertSame(6, $this->intOf('SELECT count(*) FROM crm_deals'));

        $this->migrate('up');

        self::assertSame(['new' => 1, 'contacted' => 2, 'offer' => 3, 'won' => 4, 'lost' => 5], $this->phases());
    }

    /**
     * The schema before #115 with one deal per phase, named after it; the deals in `negotiation` and `won` have two
     * stage changes each, and the first deal a newer note, which is no stage change.
     */
    private function oldShape(): void
    {
        $this->migrate('down');

        $this->connection->executeStatement("INSERT INTO crm_companies (id, name, origin) VALUES (gen_random_uuid(), 'Testhaus AG', 'manual')");
        foreach (['new', 'contacted', 'offer', 'negotiation', 'won', 'lost'] as $phase) {
            $this->connection->executeStatement(
                'INSERT INTO crm_deals (id, name, company_id, stage_code, closed_at, lost_reason, created_at, updated_at) SELECT gen_random_uuid(), ?, id, ?, ?, ?, ?, ? FROM crm_companies',
                [$phase, $phase, \in_array($phase, ['won', 'lost'], true) ? self::CLOSED_AT : null, 'lost' === $phase ? 'budget' : null, self::CREATED_AT, self::CREATED_AT],
            );
        }

        foreach (['negotiation', 'won'] as $deal) {
            $this->entry($deal, 'deal_stage_changed', '2026-05-20 09:00:00+00');
            $this->entry($deal, 'deal_stage_changed', '2026-04-10 09:00:00+00');
        }
        $this->entry('new', 'note', '2026-05-25 09:00:00+00');
    }

    private function entry(string $deal, string $type, string $at): void
    {
        $this->connection->executeStatement(<<<'SQL'
            WITH entry AS (
                INSERT INTO crm_activities (id, type_code, occurred_at, title) VALUES (gen_random_uuid(), ?, ?, 'Eintrag') RETURNING id
            )
            INSERT INTO crm_activity_deals (activity_id, deal_id) SELECT entry.id, d.id FROM entry, crm_deals d WHERE d.name = ?
            SQL, [$type, $at, $deal]);
    }

    /**
     * @return array<string, int> code => position, in order
     */
    private function phases(): array
    {
        /** @var array<string, int> $phases */
        $phases = $this->connection->fetchAllKeyValue('SELECT code, position FROM crm_deal_stages ORDER BY position');

        return $phases;
    }

    private function hasColumn(): bool
    {
        return 1 === $this->intOf("SELECT count(*) FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'crm_deals' AND column_name = 'stage_entered_at'");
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
        $this->connection->createSavepoint('m115');
        try {
            $statements();
        } catch (DbalException $e) {
            $this->connection->rollbackSavepoint('m115');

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
