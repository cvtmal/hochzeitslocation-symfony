<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Runs inside a rolled-back transaction, from an empty transport_points.
 */
final class ImportTransportPointsCommandTest extends KernelTestCase
{
    use WritesTransportPointsFiles;

    private Connection $connection;
    private CommandTester $tester;

    protected function setUp(): void
    {
        $kernel = self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->tester = new CommandTester((new Application($kernel))->find('app:geo:import-transport-points'));

        $this->connection->beginTransaction();
        $this->connection->executeStatement('DELETE FROM transport_points');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        $this->removeTransportPointsFiles();
        parent::tearDown();
    }

    public function test_prints_one_counts_line_per_kind(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester->execute(['file' => self::FIXTURE]));

        self::assertSame(
            "station: 3 created, 0 updated, 0 unchanged, 0 deleted, 0 invalid.\n"
            ."motorway_exit: 2 created, 0 updated, 0 unchanged, 0 deleted, 0 invalid.\n"
            ."airport: 2 created, 0 updated, 0 unchanged, 0 deleted, 0 invalid.\n",
            $this->tester->getDisplay(),
        );
        self::assertSame(7, (int) $this->connection->fetchOne('SELECT count(*) FROM transport_points'));
    }

    public function test_dry_run_says_so_and_writes_nothing(): void
    {
        $file = $this->transportPointsFile('station,8505000,Luzern,47.050170,8.310230', 'ferry,1,Luzern Schiffstation,47.05,8.31');

        self::assertSame(Command::SUCCESS, $this->tester->execute(['file' => $file, '--dry-run' => true]));

        self::assertSame(
            "[dry run] station: 1 created, 0 updated, 0 unchanged, 0 deleted, 0 invalid.\n"
            ."[dry run] 1 rows with an unknown kind skipped.\n",
            $this->tester->getDisplay(),
        );
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM transport_points'));
    }

    public function test_missing_file_fails(): void
    {
        self::assertSame(Command::FAILURE, $this->tester->execute(['file' => '/nonexistent/transport_points.csv']));
        self::assertStringContainsString('is not a readable file', (string) preg_replace('/\s+/', ' ', $this->tester->getDisplay()));
    }

    public function test_wrong_header_fails(): void
    {
        $file = $this->transportPointsFile();
        file_put_contents($file, "kind;ref;name;lat;lng\n");

        self::assertSame(Command::FAILURE, $this->tester->execute(['file' => $file]));
        self::assertStringContainsString('has an unexpected header', (string) preg_replace('/\s+/', ' ', $this->tester->getDisplay()));
    }
}
