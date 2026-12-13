<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Geo\ValueObject\TransportKind;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\RecomputeVenueDistances;
use App\Venues\ValueObject\RecomputeDistancesResult;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * RecomputeVenueDistances (#85) through command.bus on the Geo fixture, in a rolled-back transaction: every
 * venue counted, a pair set by hand kept, a second run and a dry run write nothing, one listings purge after a
 * run that changed a pair. Results are read by SQL, because the handler clears the entity manager.
 */
final class RecomputeVenueDistancesTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use RollsBackDatabase;
    use UsesTransportPoints;

    public function test_it_recomputes_every_venue_and_counts(): void
    {
        $this->loadPoints();
        [$kriens, $manual, $placeless] = $this->threeVenues();
        $venues = (int) $this->connection->fetchOne('SELECT count(*) FROM venues');

        $result = $this->recompute();

        self::assertSame($venues, $result->venues);
        self::assertSame(2, $result->changed);
        self::assertSame($venues - 2, $result->unchanged);
        self::assertSame(1, $result->withoutCoordinates);
        self::assertSame(1, $result->manualKept);
        self::assertSame([...$this->nearest(TransportKind::Station, self::KRIENS_LAT, self::KRIENS_LNG), false], $this->storedPairs($kriens)[0]);
        self::assertSame(['0.4', 'Haltestelle Sonnenberg', true], $this->storedPairs($manual)[0]);
        self::assertSame([...$this->nearest(TransportKind::Airport, self::LUZERN_LAT, self::LUZERN_LNG), false], $this->storedPairs($manual)[2]);
        self::assertSame(['1.0', 'Irgendwo', false], $this->storedPairs($placeless)[0]);
        self::assertSame(1, $this->purger()->listings);
    }

    public function test_a_second_run_changes_nothing_and_purges_nothing(): void
    {
        $this->loadPoints();
        $this->threeVenues();
        $this->recompute();
        $purges = $this->purger()->listings;

        $result = $this->recompute();

        self::assertSame(0, $result->changed);
        self::assertSame($result->venues, $result->unchanged);
        self::assertSame($purges, $this->purger()->listings);
    }

    public function test_a_dry_run_counts_and_writes_nothing(): void
    {
        $this->loadPoints();
        [$kriens] = $this->threeVenues();

        $result = $this->recompute(dryRun: true);

        self::assertSame(2, $result->changed);
        self::assertSame([[null, null, false], [null, null, false], [null, null, false]], $this->storedPairs($kriens));
        self::assertSame(0, $this->purger()->listings);
    }

    /**
     * A venue at Kriens, one at Luzern with a station pair set by hand, one without coordinates.
     *
     * @return array{int, int, int} their numbers
     */
    private function threeVenues(): array
    {
        $kriens = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG);
        $manual = $this->venueAtPin(self::LUZERN_LAT, self::LUZERN_LNG);
        $manual->changeDistances('0.4', 'Haltestelle Sonnenberg', null, null, null, null);
        $manual->changeDistanceFlags(true, false, false);
        $placeless = VenueFactory::new()->withoutLocation()->create();
        $placeless->changeDistances('1.0', 'Irgendwo', null, null, null, null);
        $this->em->flush();

        return [$kriens->number(), $manual->number(), $placeless->number()];
    }

    private function recompute(bool $dryRun = false): RecomputeDistancesResult
    {
        $result = $this->dispatch(new RecomputeVenueDistances($dryRun));
        self::assertInstanceOf(RecomputeDistancesResult::class, $result);

        return $result;
    }
}
