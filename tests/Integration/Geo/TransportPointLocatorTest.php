<?php

declare(strict_types=1);

namespace App\Tests\Integration\Geo;

use App\Geo\Command\ImportTransportPoints;
use App\Geo\ReadModel\TransportPointLocator;
use App\Geo\ValueObject\TransportKind;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Runs on the fixture inside a rolled-back transaction, from an empty transport_points.
 */
final class TransportPointLocatorTest extends KernelTestCase
{
    use WritesTransportPointsFiles;

    // Sonnenbergstrasse, Kriens: about 0.9 km west of Kriens Mattenhof.
    private const KRIENS_LAT = 47.0336;
    private const KRIENS_LNG = 8.2785;

    private Connection $connection;
    private TransportPointLocator $locator;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->locator = new TransportPointLocator($connection);

        $this->connection->beginTransaction();
        $this->connection->executeStatement('DELETE FROM transport_points');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_nearest_point_of_each_kind(): void
    {
        $this->importFixture();

        $station = $this->locator->nearest(TransportKind::Station, self::KRIENS_LAT, self::KRIENS_LNG);
        $exit = $this->locator->nearest(TransportKind::MotorwayExit, self::KRIENS_LAT, self::KRIENS_LNG);
        $airport = $this->locator->nearest(TransportKind::Airport, self::KRIENS_LAT, self::KRIENS_LNG);

        self::assertNotNull($station);
        self::assertSame('Kriens Mattenhof', $station->name);
        self::assertEqualsWithDelta(self::km(47.03264, 8.28975), $station->km, 0.06);
        self::assertNotNull($exit);
        self::assertSame('Kriens', $exit->name);
        self::assertEqualsWithDelta(self::km(47.03648, 8.29671), $exit->km, 0.06);
        self::assertNotNull($airport);
        self::assertSame('Flughafen Zürich', $airport->name);
        self::assertEqualsWithDelta(self::km(47.458056, 8.548056), $airport->km, 0.06);
    }

    public function test_distance_is_rounded_to_a_tenth_of_a_km(): void
    {
        $this->importFixture();

        foreach (TransportKind::cases() as $kind) {
            $match = $this->locator->nearest($kind, self::KRIENS_LAT, self::KRIENS_LNG);
            self::assertNotNull($match);
            self::assertSame(round($match->km, 1), $match->km);
        }
        // The same point as the station: 0 km, not a float residue.
        $match = $this->locator->nearest(TransportKind::Station, 47.05017, 8.31023);
        self::assertNotNull($match);
        self::assertSame('Luzern', $match->name);
        self::assertSame(0.0, $match->km);
    }

    public function test_nothing_within_the_radius_gives_null(): void
    {
        $this->importFixture();

        // Lower Engadine, about 165 km from Luzern: beyond the 150 km of stations and exits.
        self::assertNull($this->locator->nearest(TransportKind::Station, 46.80, 10.45));
        self::assertNull($this->locator->nearest(TransportKind::MotorwayExit, 46.80, 10.45));
        // Airports search 400 km.
        self::assertNotNull($this->locator->nearest(TransportKind::Airport, 46.80, 10.45));
    }

    public function test_has_kind(): void
    {
        foreach (TransportKind::cases() as $kind) {
            self::assertFalse($this->locator->hasKind($kind));
        }

        $this->import($this->transportPointsFile('station,8505000,Luzern,47.050170,8.310230'));

        self::assertTrue($this->locator->hasKind(TransportKind::Station));
        self::assertFalse($this->locator->hasKind(TransportKind::MotorwayExit));
        self::assertFalse($this->locator->hasKind(TransportKind::Airport));
        self::assertNull($this->locator->nearest(TransportKind::Airport, self::KRIENS_LAT, self::KRIENS_LNG));
        $this->removeTransportPointsFiles();
    }

    private function importFixture(): void
    {
        $this->import(self::FIXTURE);
    }

    private function import(string $file): void
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new ImportTransportPoints($file));
    }

    /**
     * Great-circle km from the Kriens point on earthdistance's sphere (6378.168 km).
     */
    private static function km(float $lat, float $lng): float
    {
        $p1 = deg2rad(self::KRIENS_LAT);
        $p2 = deg2rad($lat);
        $a = sin(($p2 - $p1) / 2) ** 2 + cos($p1) * cos($p2) * sin(deg2rad($lng - self::KRIENS_LNG) / 2) ** 2;

        return 2 * 6378.168 * asin(sqrt($a));
    }
}
