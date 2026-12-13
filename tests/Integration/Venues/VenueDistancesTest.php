<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Geo\ValueObject\TransportKind;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Entity\Venue;
use App\Venues\VenueDistances;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * VenueDistances (#85, P-4, P-7) on the Geo fixture inside a rolled-back transaction: three named pairs, a pair
 * set by hand left alone, a kind without points left alone, nothing within the radius empties the pair.
 */
final class VenueDistancesTest extends KernelTestCase
{
    use Factories;
    use RollsBackDatabase;
    use UsesTransportPoints;

    protected function tearDown(): void
    {
        $this->removeTransportPointsFiles();
        $this->em->clear();
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function test_the_three_pairs_come_from_the_nearest_points(): void
    {
        $this->loadPoints();
        $venue = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG);

        self::assertTrue($this->distances()->recompute($venue));
        $this->em->flush();

        $station = $this->nearest(TransportKind::Station, self::KRIENS_LAT, self::KRIENS_LNG);
        $highway = $this->nearest(TransportKind::MotorwayExit, self::KRIENS_LAT, self::KRIENS_LNG);
        $airport = $this->nearest(TransportKind::Airport, self::KRIENS_LAT, self::KRIENS_LNG);
        self::assertSame('Kriens Mattenhof', $station[1]);
        self::assertSame('Kriens', $highway[1]);
        self::assertSame('Flughafen Zürich', $airport[1]);
        self::assertSame([[...$station, false], [...$highway, false], [...$airport, false]], $this->storedPairs($venue->number()));
    }

    public function test_a_second_run_changes_nothing(): void
    {
        $this->loadPoints();
        $venue = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG);
        $this->distances()->recompute($venue);
        $this->em->flush();

        self::assertFalse($this->distances()->recompute($this->reloaded($venue)));
    }

    public function test_a_dry_run_says_what_would_change_and_writes_nothing(): void
    {
        $this->loadPoints();
        $venue = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG);

        self::assertTrue($this->distances()->recompute($venue, dryRun: true));
        $this->em->flush();

        self::assertSame([[null, null, false], [null, null, false], [null, null, false]], $this->storedPairs($venue->number()));
    }

    public function test_a_pair_set_by_hand_is_left_alone(): void
    {
        $this->loadPoints();
        $venue = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG);
        $venue->changeDistances('0.4', 'Haltestelle Sonnenberg', null, null, null, null);
        $venue->changeDistanceFlags(true, false, false);
        $this->em->flush();

        $this->distances()->recompute($venue);
        $this->em->flush();

        $pairs = $this->storedPairs($venue->number());
        self::assertSame(['0.4', 'Haltestelle Sonnenberg', true], $pairs[0]);
        self::assertSame([...$this->nearest(TransportKind::MotorwayExit, self::KRIENS_LAT, self::KRIENS_LNG), false], $pairs[1]);
    }

    public function test_a_kind_without_points_leaves_its_pair_alone(): void
    {
        $this->loadPoints($this->transportPointsFile('station,8505000,Luzern,47.050170,8.310230'));
        $venue = $this->venueAtPin(self::LUZERN_LAT, self::LUZERN_LNG);
        $venue->changeDistances('3.0', 'Alter Bahnhof', '2.5', 'Alte Ausfahrt', '40.0', 'Alter Flughafen');
        $this->em->flush();

        $this->distances()->recompute($venue);
        $this->em->flush();

        self::assertSame([
            ['0.0', 'Luzern', false],
            ['2.5', 'Alte Ausfahrt', false],
            ['40.0', 'Alter Flughafen', false],
        ], $this->storedPairs($venue->number()));
    }

    public function test_an_empty_table_changes_nothing(): void
    {
        $this->noPoints();
        $venue = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG);
        $venue->changeDistances('1.2', 'Kriens', null, null, null, null);
        $this->em->flush();

        self::assertFalse($this->distances()->recompute($venue));
    }

    public function test_nothing_within_the_radius_empties_the_pair(): void
    {
        // Genève Cornavin is about 290 km from St. Margrethen, beyond the station radius of 150 km.
        $this->loadPoints($this->transportPointsFile('station,8501008,Genève,46.210208,6.142435'));
        $venue = $this->venueAtPin(47.4517, 9.6400);
        $venue->changeDistances('0.3', 'St. Margrethen', null, null, null, null);
        $this->em->flush();

        self::assertTrue($this->distances()->recompute($venue));
        $this->em->flush();

        self::assertSame([null, null, false], $this->storedPairs($venue->number())[0]);
    }

    public function test_a_venue_without_coordinates_keeps_its_pairs(): void
    {
        $this->loadPoints();
        $venue = VenueFactory::new()->withoutLocation()->create();
        $venue->changeDistances('1.0', 'Irgendwo', null, null, null, null);
        $this->em->flush();

        self::assertFalse($this->distances()->recompute($venue));
    }

    private function distances(): VenueDistances
    {
        $distances = self::getContainer()->get(VenueDistances::class);
        self::assertInstanceOf(VenueDistances::class, $distances);

        return $distances;
    }

    private function reloaded(Venue $venue): Venue
    {
        $this->em->clear();
        $found = $this->em->getRepository(Venue::class)->findOneBy(['number' => $venue->number()]);
        self::assertInstanceOf(Venue::class, $found);

        return $found;
    }
}
