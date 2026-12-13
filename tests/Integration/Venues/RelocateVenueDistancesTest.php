<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Geo\ValueObject\TransportKind;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\RelocateVenue;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The address card's distances (#85, P-5, P-6) through RelocateVenue on the Geo fixture: moving the pin
 * recomputes the pairs, a pair the card changed is set by hand and survives a later move, emptying a pair clears
 * its flag and computes it again.
 */
final class RelocateVenueDistancesTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use RollsBackDatabase;
    use UsesTransportPoints;

    public function test_moving_the_pin_recomputes_the_pairs(): void
    {
        $this->loadPoints();
        $venue = $this->venueAtPin(self::LUZERN_LAT, self::LUZERN_LNG);

        $this->dispatch($this->command($venue, ['lat', 'lng'], lat: self::KRIENS_LAT, lng: self::KRIENS_LNG));

        self::assertSame([
            [...$this->nearest(TransportKind::Station, self::KRIENS_LAT, self::KRIENS_LNG), false],
            [...$this->nearest(TransportKind::MotorwayExit, self::KRIENS_LAT, self::KRIENS_LNG), false],
            [...$this->nearest(TransportKind::Airport, self::KRIENS_LAT, self::KRIENS_LNG), false],
        ], $this->storedPairs($venue->number()));
        self::assertSame('Kriens Mattenhof', $this->storedPairs($venue->number())[0][1]);
    }

    public function test_a_corrected_pair_is_set_by_hand_and_survives_the_next_move(): void
    {
        $this->loadPoints();
        $venue = $this->venueAtPin(self::LUZERN_LAT, self::LUZERN_LNG);
        $this->dispatch($this->command($venue, ['lat', 'lng'], lat: self::KRIENS_LAT, lng: self::KRIENS_LNG));

        $this->dispatch($this->command($this->reload($venue), ['stationKm', 'stationName'], station: ['0.4', 'Haltestelle Sonnenberg']));
        self::assertSame(['0.4', 'Haltestelle Sonnenberg', true], $this->storedPairs($venue->number())[0]);

        $this->dispatch($this->command($this->reload($venue), ['lat', 'lng'], lat: self::LUZERN_LAT, lng: self::LUZERN_LNG));

        $pairs = $this->storedPairs($venue->number());
        self::assertSame(['0.4', 'Haltestelle Sonnenberg', true], $pairs[0]);
        self::assertSame([...$this->nearest(TransportKind::MotorwayExit, self::LUZERN_LAT, self::LUZERN_LNG), false], $pairs[1]);
    }

    public function test_emptying_a_pair_clears_the_flag_and_computes_it_again(): void
    {
        $this->loadPoints();
        $venue = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG);
        $this->dispatch($this->command($venue, ['stationKm', 'stationName'], station: ['0.4', 'Haltestelle Sonnenberg']));
        self::assertTrue($this->storedPairs($venue->number())[0][2]);

        $this->dispatch($this->command($this->reload($venue), ['stationKm', 'stationName'], station: [null, null]));

        self::assertSame([...$this->nearest(TransportKind::Station, self::KRIENS_LAT, self::KRIENS_LNG), false], $this->storedPairs($venue->number())[0]);
    }

    public function test_a_save_that_leaves_the_pin_computes_nothing(): void
    {
        $this->loadPoints();
        $venue = $this->venueAtPin(self::KRIENS_LAT, self::KRIENS_LNG);

        $this->dispatch($this->command($venue, ['canton'], canton: 'lu'));

        self::assertSame([[null, null, false], [null, null, false], [null, null, false]], $this->storedPairs($venue->number()));
    }

    public function test_without_points_a_move_keeps_the_pairs(): void
    {
        $this->noPoints();
        $venue = $this->venueAtPin(self::LUZERN_LAT, self::LUZERN_LNG);
        $venue->changeDistances('0.1', 'Luzern', null, null, null, null);
        $this->em->flush();

        $this->dispatch($this->command($this->reload($venue), ['lat', 'lng'], lat: self::KRIENS_LAT, lng: self::KRIENS_LNG));

        self::assertSame(['0.1', 'Luzern', false], $this->storedPairs($venue->number())[0]);
    }

    /**
     * The card as loaded from the venue, with the given fields changed.
     *
     * @param list<string>                 $changed
     * @param array{?string, ?string}|null $station
     */
    private function command(Venue $venue, array $changed, ?float $lat = null, ?float $lng = null, ?array $station = null, ?string $canton = null): RelocateVenue
    {
        $km = static fn (?float $value): ?string => null === $value ? null : \sprintf('%.1f', $value);

        return new RelocateVenue(
            $venue->number(),
            $this->token($venue),
            $changed,
            null,
            $canton,
            $venue->street(),
            $lat ?? $venue->lat(),
            $lng ?? $venue->lng(),
            null === $station ? $km($venue->distanceStationKm()) : $station[0],
            null === $station ? $venue->stationName() : $station[1],
            $km($venue->distanceHighwayKm()),
            $venue->highwayName(),
            $km($venue->distanceAirportKm()),
            $venue->airportName(),
            [],
        );
    }
}
