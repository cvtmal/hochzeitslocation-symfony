<?php

declare(strict_types=1);

namespace App\Tests\Integration\Migrations;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * crm_tasks.assignee_id without NOT NULL, run down and up inside the test's transaction, which the rollback in
 * tearDown() undoes.
 */
final class TaskOfEverybodyMigrationTest extends KernelTestCase
{
    /** Loaded by path, not autoloaded, as in DealPhasesMigrationTest. */
    private const MIGRATION_FILE = 'migrations/Version20270102124621.php';

    private const USERS = [
        // id => role, active, created
        '019a0000-0000-7000-8000-00000000e001' => ['admin', 'false', '2020-01-01'],
        '019a0000-0000-7000-8000-00000000e002' => ['editor', 'true', '2020-01-02'],
        '019a0000-0000-7000-8000-00000000e003' => ['admin', 'true', '2020-01-03'],
        '019a0000-0000-7000-8000-00000000e004' => ['admin', 'true', '2020-01-04'],
    ];
    private const EDITOR = '019a0000-0000-7000-8000-00000000e002';
    private const OLDEST_ACTIVE_ADMIN = '019a0000-0000-7000-8000-00000000e003';

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        $this->connection->executeStatement('DELETE FROM crm_tasks');
        foreach (self::USERS as $id => [$role, $active, $created]) {
            $this->connection->executeStatement("INSERT INTO admin_users (id, email, display_name, password_hash, role, is_active, created_at) VALUES (?, ?, 'Nora Frei', 'x', ?, ?, ?)", [$id, $id.'@example.test', $role, $active, $created]);
        }
        foreach (['Alle' => null, 'Nora' => self::EDITOR] as $title => $assignee) {
            $this->connection->executeStatement("INSERT INTO crm_tasks (id, title, due_on, assignee_id) VALUES (gen_random_uuid(), ?, '2027-01-05', ?)", [$title, $assignee]);
        }
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_down_gives_the_tasks_of_everybody_to_the_oldest_active_admin(): void
    {
        $this->migrate('down');

        self::assertSame(['Alle' => self::OLDEST_ACTIVE_ADMIN, 'Nora' => self::EDITOR], $this->assignees());
        self::assertSame('NO', $this->isNullable());
    }

    public function test_up_runs_again_and_keeps_every_assignee(): void
    {
        $this->migrate('down');

        $this->migrate('up');

        self::assertSame(['Alle' => self::OLDEST_ACTIVE_ADMIN, 'Nora' => self::EDITOR], $this->assignees());
        self::assertSame('YES', $this->isNullable());
    }

    /**
     * @return array<mixed>
     */
    private function assignees(): array
    {
        return $this->connection->fetchAllKeyValue('SELECT title, assignee_id FROM crm_tasks ORDER BY title');
    }

    private function isNullable(): string
    {
        return (string) $this->connection->fetchOne("SELECT is_nullable FROM information_schema.columns WHERE table_schema = current_schema() AND table_name = 'crm_tasks' AND column_name = 'assignee_id'");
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
