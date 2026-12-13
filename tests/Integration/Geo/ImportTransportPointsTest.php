<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

use App\Geo\Command\ImportTransportPoints;
use App\Geo\Exception\InvalidTransportPointsFile;
use App\Geo\ValueObject\ImportTransportPointsResult;
use App\Geo\ValueObject\TransportKind;
use App\Geo\ValueObject\TransportPointCounts;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Every test runs inside a transaction that is rolled back, and starts from an empty
 * transport_points, so no row reaches another test (P-4: an empty kind is left alone).
 */
final class ImportTransportPointsTest extends KernelTestCase
{
    use WritesTransportPointsFiles;

    private Connection $connection;
    private MessageBusInterface $bus;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $this->bus = $bus;

        $this->connection->beginTransaction();
        $this->connection->executeStatement('DELETE FROM transport_points');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        $this->removeTransportPointsFiles();
        parent::tearDown();
    }

    public function test_first_run_creates_every_row(): void
    {
        $result = $this->import(self::FIXTURE);

        self::assertEquals(new TransportPointCounts(3, 0, 0, 0, 0), $result->for(TransportKind::Station));
        self::assertEquals(new TransportPointCounts(2, 0, 0, 0, 0), $result->for(TransportKind::MotorwayExit));
        self::assertEquals(new TransportPointCounts(2, 0, 0, 0, 0), $result->for(TransportKind::Airport));
        self::assertSame(0, $result->unknownKind);
        self::assertSame(7, $this->rowCount());

        $kriens = $this->connection->fetchAssociative("SELECT name, lat, lng FROM transport_points WHERE kind = 'motorway_exit' AND ref = '28 Kriens'");
        self::assertIsArray($kriens);
        self::assertSame('Kriens', $kriens['name']);
        self::assertEqualsWithDelta(47.03648, (float) $kriens['lat'], 1e-9);
        self::assertEqualsWithDelta(8.29671, (float) $kriens['lng'], 1e-9);
    }

    public function test_second_run_changes_nothing(): void
    {
        $this->import(self::FIXTURE);
        $before = $this->rows();

        $result = $this->import(self::FIXTURE);

        self::assertEquals(new TransportPointCounts(0, 0, 3, 0, 0), $result->for(TransportKind::Station));
        self::assertEquals(new TransportPointCounts(0, 0, 2, 0, 0), $result->for(TransportKind::MotorwayExit));
        self::assertEquals(new TransportPointCounts(0, 0, 2, 0, 0), $result->for(TransportKind::Airport));
        self::assertSame($before, $this->rows());
    }

    public function test_a_changed_name_or_position_updates_the_row_and_keeps_its_id(): void
    {
        $this->import(self::FIXTURE);
        $id = $this->connection->fetchOne("SELECT id FROM transport_points WHERE kind = 'station' AND ref = '8505000'");

        $file = $this->transportPointsFile(
            'station,8505000,Luzern Bahnhof,47.050170,8.310230',
            'station,8505012,Kriens Mattenhof,47.032700,8.289750',
            'station,8505013,Horw,47.016990,8.309140',
        );
        $result = $this->import($file);

        self::assertEquals(new TransportPointCounts(0, 2, 1, 0, 0), $result->for(TransportKind::Station));
        self::assertSame(
            ['id' => $id, 'name' => 'Luzern Bahnhof'],
            $this->connection->fetchAssociative("SELECT id, name FROM transport_points WHERE kind = 'station' AND ref = '8505000'"),
        );
        self::assertEqualsWithDelta(47.0327, (float) $this->connection->fetchOne("SELECT lat FROM transport_points WHERE ref = '8505012'"), 1e-9);
    }

    public function test_a_ref_missing_from_the_file_is_deleted_only_for_kinds_in_the_file(): void
    {
        $this->import(self::FIXTURE);

        $result = $this->import($this->transportPointsFile(
            'station,8505000,Luzern,47.050170,8.310230',
            'station,8505013,Horw,47.016990,8.309140',
        ));

        self::assertEquals(new TransportPointCounts(0, 0, 2, 1, 0), $result->for(TransportKind::Station));
        self::assertNull($result->for(TransportKind::MotorwayExit));
        self::assertNull($result->for(TransportKind::Airport));
        self::assertSame(['8505000', '8505013'], $this->refs(TransportKind::Station));
        self::assertSame(['26 Emmen-Süd', '28 Kriens'], $this->refs(TransportKind::MotorwayExit));
        self::assertSame(['LSGG', 'LSZH'], $this->refs(TransportKind::Airport));
    }

    public function test_a_dry_run_counts_and_writes_nothing(): void
    {
        $result = $this->import(self::FIXTURE, dryRun: true);

        self::assertEquals(new TransportPointCounts(3, 0, 0, 0, 0), $result->for(TransportKind::Station));
        self::assertSame(0, $this->rowCount());

        $this->import(self::FIXTURE);
        $before = $this->rows();
        $result = $this->import($this->transportPointsFile('station,8505000,Luzern Bahnhof,47.050170,8.310230'), dryRun: true);

        self::assertEquals(new TransportPointCounts(0, 1, 0, 2, 0), $result->for(TransportKind::Station));
        self::assertSame($before, $this->rows());
    }

    public function test_invalid_rows_are_counted_and_skipped(): void
    {
        $result = $this->import($this->transportPointsFile(
            'station,8505000,Luzern,47.050170,8.310230',
            'station,8505000,Luzern again,47.050170,8.310230',
            'station,8505099,,47.0,8.3',
            'station,8505098,Nowhere,52.5,13.4',
            'station,8505097,Not a number,abc,8.3',
            'station,8505096,Too few columns,47.0',
            'motorway_exit,,No ref,47.0,8.3',
            'ferry,1,Luzern Schiffstation,47.0,8.3',
        ));

        self::assertEquals(new TransportPointCounts(1, 0, 0, 0, 5), $result->for(TransportKind::Station));
        self::assertEquals(new TransportPointCounts(0, 0, 0, 0, 1), $result->for(TransportKind::MotorwayExit));
        self::assertNull($result->for(TransportKind::Airport));
        self::assertSame(1, $result->unknownKind);
        self::assertSame(['8505000'], $this->refs(TransportKind::Station));
        self::assertSame('Luzern', $this->connection->fetchOne("SELECT name FROM transport_points WHERE ref = '8505000'"));
    }

    public function test_a_kind_with_only_invalid_rows_is_left_alone(): void
    {
        $this->import(self::FIXTURE);

        $result = $this->import($this->transportPointsFile('airport,LSZH,Flughafen Zürich,99,8.5'));

        self::assertEquals(new TransportPointCounts(0, 0, 0, 0, 1), $result->for(TransportKind::Airport));
        self::assertSame(['LSGG', 'LSZH'], $this->refs(TransportKind::Airport));
    }

    public function test_an_unexpected_header_is_refused(): void
    {
        $file = $this->transportPointsFile();
        file_put_contents($file, "type,ref,name,lat,lng\nstation,8505000,Luzern,47.05,8.31\n");

        try {
            $this->import($file);
            self::fail('The import accepted a wrong header.');
        } catch (HandlerFailedException $failure) {
            self::assertInstanceOf(InvalidTransportPointsFile::class, $failure->getPrevious());
        }
        self::assertSame(0, $this->rowCount());
    }

    private function import(string $file, bool $dryRun = false): ImportTransportPointsResult
    {
        $result = $this->bus->dispatch(new ImportTransportPoints($file, $dryRun))->last(HandledStamp::class)?->getResult();
        self::assertInstanceOf(ImportTransportPointsResult::class, $result);

        return $result;
    }

    private function rowCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM transport_points');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(): array
    {
        return $this->connection->fetchAllAssociative('SELECT id, kind, ref, name, lat, lng FROM transport_points ORDER BY kind, ref');
    }

    /**
     * @return list<string>
     */
    private function refs(TransportKind $kind): array
    {
        /** @var list<string> $refs */
        $refs = $this->connection->fetchFirstColumn('SELECT ref FROM transport_points WHERE kind = :kind ORDER BY ref', ['kind' => $kind->value]);

        return $refs;
    }
}
