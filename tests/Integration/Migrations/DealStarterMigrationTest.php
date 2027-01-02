<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The deal-start-open migration, run down and up inside the test's transaction (Postgres DDL is transactional, so the
 * rollback in tearDown() puts app_test back on the head schema).
 */
final class DealStarterMigrationTest extends KernelTestCase
{
    /** Loaded by path, not autoloaded, as in DealPhasesMigrationTest. */
    private const MIGRATION_FILE = 'migrations/Version20270102111154.php';

    private const STARTER = '019a0000-0000-7000-8000-00000000d001';
    private const OTHER = '019a0000-0000-7000-8000-00000000d002';

    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();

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

    public function test_up_takes_the_starter_from_the_audit_log(): void
    {
        $this->oldShape();

        $this->migrate('up');

        self::assertSame([
            'by console' => null,
            'not logged' => null,
            'only edited' => null,
            'started' => self::STARTER,
        ], $this->connection->fetchAllKeyValue('SELECT name, started_by_id FROM crm_deals ORDER BY name'));
        // Nothing recorded whether an older name was typed, so no later package change may replace one.
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_deals WHERE name_generated'));
    }

    public function test_down_removes_both_columns_and_up_runs_again(): void
    {
        $this->oldShape();
        $this->migrate('up');

        $this->migrate('down');

        self::assertSame([], $this->columns());
        self::assertSame(4, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_deals'));

        $this->migrate('up');

        self::assertSame(['name_generated', 'started_by_id'], $this->columns());
        self::assertSame(self::STARTER, $this->connection->fetchOne("SELECT started_by_id FROM crm_deals WHERE name = 'started'"));
    }

    /**
     * The schema before the migration with four deals, each named after what the audit log says about it.
     */
    private function oldShape(): void
    {
        $this->migrate('down');

        foreach ([self::STARTER, self::OTHER] as $id) {
            $this->connection->executeStatement("INSERT INTO admin_users (id, email, display_name, password_hash, role) VALUES (?, ?, 'Nora Frei', 'x', 'editor')", [$id, $id.'@example.test']);
        }
        $this->connection->executeStatement("INSERT INTO crm_companies (id, name, origin) VALUES (gen_random_uuid(), 'Testhaus AG', 'manual')");
        foreach (['started', 'only edited', 'by console', 'not logged'] as $deal) {
            $this->connection->executeStatement("INSERT INTO crm_deals (id, name, company_id, stage_code) SELECT gen_random_uuid(), ?, id, 'new' FROM crm_companies", [$deal]);
        }

        $this->logged('started', 'CreateDeal', self::STARTER);
        $this->logged('started', 'ChangeDealProperty', self::OTHER);
        $this->logged('only edited', 'ChangeDealProperty', self::OTHER);
        $this->logged('by console', 'CreateDeal', null);
    }

    private function logged(string $deal, string $command, ?string $actor): void
    {
        $this->connection->executeStatement(
            "INSERT INTO admin_audit_log (id, actor_type, actor_id, command, subject_type, subject_id, changes) SELECT gen_random_uuid(), ?, ?, ?, 'deal', id::text, '{}' FROM crm_deals WHERE name = ?",
            [null === $actor ? 'console' : 'admin_user', $actor, 'App\Crm\Command\\'.$command, $deal],
        );
    }

    /**
     * @return list<mixed>
     */
    private function columns(): array
    {
        return $this->connection->fetchFirstColumn("SELECT column_name FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'crm_deals' AND column_name IN ('started_by_id', 'name_generated') ORDER BY column_name");
    }

    /** A fresh instance per direction: addSql() accumulates. */
    private function migrate(string $direction): void
    {
        $file = \dirname(__DIR__, 3).'/'.self::MIGRATION_FILE;
        require_once $file;
        $class = 'DoctrineMigrations\\'.basename($file, '.php');
        $migration = new $class($this->connection, new NullLogger());
        self::assertInstanceOf(AbstractMigration::class, $migration);

        'up' === $direction ? $migration->up(new Schema()) : $migration->down(new Schema());
        foreach ($migration->getSql() as $query) {
            $this->connection->executeStatement($query->getStatement(), $query->getParameters(), $query->getTypes());
        }
    }
}
