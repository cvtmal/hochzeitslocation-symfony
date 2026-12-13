<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Geo\Command\ImportTransportPoints;
use App\Geo\ReadModel\TransportPointLocator;
use App\Geo\ValueObject\TransportKind;
use App\Tests\Integration\Geo\WritesTransportPointsFiles;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The #85 distance tests: `transport_points` emptied and filled from the Geo fixture (or a throwaway file) inside
 * the test's rolled-back transaction (RollsBackDatabase), so nothing leaks into another test, and venues with
 * their own pin and no town. Needs `$this->connection`.
 */
trait UsesTransportPoints
{
    use WritesTransportPointsFiles;

    // Sonnenbergstrasse, Kriens: Kriens Mattenhof, the exit «28 Kriens» and Zürich airport are nearest.
    private const float KRIENS_LAT = 47.0336;
    private const float KRIENS_LNG = 8.2785;
    // On Luzern station.
    private const float LUZERN_LAT = 47.05017;
    private const float LUZERN_LNG = 8.31023;

    private function loadPoints(?string $file = null): void
    {
        $this->connection->executeStatement('DELETE FROM transport_points');
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new ImportTransportPoints($file ?? self::FIXTURE));
    }

    private function noPoints(): void
    {
        $this->connection->executeStatement('DELETE FROM transport_points');
    }

    private function venueAtPin(float $lat, float $lng): Venue
    {
        return VenueFactory::new()->withoutLocation()->create(['status' => VenueStatus::Unpublished, 'lat' => $lat, 'lng' => $lng]);
    }

    /**
     * The pair the locator gives, as VenueDistances stores it.
     *
     * @return array{?string, ?string}
     */
    private function nearest(TransportKind $kind, float $lat, float $lng): array
    {
        $match = (new TransportPointLocator($this->connection))->nearest($kind, $lat, $lng);

        return null === $match ? [null, null] : [\sprintf('%.1f', $match->km), $match->name];
    }

    /**
     * The stored pairs and flags by SQL, as `[station, highway, airport]` of `[km, name, manual]`.
     *
     * @return list<array{?string, ?string, bool}>
     */
    private function storedPairs(int $number): array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT distance_station_km::text AS sk, station_name AS sn, distance_station_manual AS sm,
                    distance_highway_km::text AS hk, highway_name AS hn, distance_highway_manual AS hm,
                    distance_airport_km::text AS ak, airport_name AS an, distance_airport_manual AS am
             FROM venues WHERE number = ?',
            [$number],
        );
        self::assertIsArray($row);

        return [
            [$row['sk'], $row['sn'], (bool) $row['sm']],
            [$row['hk'], $row['hn'], (bool) $row['hm']],
            [$row['ak'], $row['an'], (bool) $row['am']],
        ];
    }
}
