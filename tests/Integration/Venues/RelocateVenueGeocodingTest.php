<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Geo\ValueObject\TransportKind;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Http\SwisstopoSearchResponses;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\RelocateVenue;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The address card asks swisstopo for a changed address (#85, R-45, P-1, P-2) through RelocateVenue: a hit
 * becomes the pin and the distances follow it, a miss takes the town centre and flags it, a moved pin and
 * "Ortsmitte übernehmen" ask nothing. swisstopo is SwisstopoSearchResponses, never the network.
 */
final class RelocateVenueGeocodingTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase {
        setUp as private rollsBackSetUp;
        tearDown as private rollsBackTearDown;
    }
    use UsesTransportPoints;

    private const string KRIENS = '6010 Kriens';
    private const string STREET = 'Sonnenbergstrasse 12';
    private const string SEARCH_TEXT = 'Sonnenbergstrasse 12 6010 Kriens';
    // A point on Sonnenbergstrasse, away from the town centre.
    private const float HIT_LAT = 47.03412;
    private const float HIT_LNG = 8.27311;

    protected function setUp(): void
    {
        SwisstopoSearchResponses::reset();
        $this->rollsBackSetUp();
        $this->loadPoints();
    }

    protected function tearDown(): void
    {
        SwisstopoSearchResponses::reset();
        $this->rollsBackTearDown();
    }

    public function test_a_found_address_becomes_the_pin_and_the_distances_follow(): void
    {
        $venue = $this->venueAtKriensCentre();
        SwisstopoSearchResponses::answer(self::SEARCH_TEXT, self::HIT_LAT, self::HIT_LNG);

        $this->dispatch($this->command($venue, ['street'], street: self::STREET));

        $saved = $this->reload($venue);
        self::assertSame([self::SEARCH_TEXT], SwisstopoSearchResponses::requested());
        self::assertSame(self::HIT_LAT, $saved->lat());
        self::assertSame(self::HIT_LNG, $saved->lng());
        self::assertFalse($saved->coordinatesFromTown());
        self::assertSame(self::STREET, $saved->street());
        self::assertSame('lu', $saved->canton()?->code());
        self::assertSame([
            [...$this->nearest(TransportKind::Station, self::HIT_LAT, self::HIT_LNG), false],
            [...$this->nearest(TransportKind::MotorwayExit, self::HIT_LAT, self::HIT_LNG), false],
            [...$this->nearest(TransportKind::Airport, self::HIT_LAT, self::HIT_LNG), false],
        ], $this->storedPairs($venue->number()));
        self::assertSame('Kriens Mattenhof', $this->storedPairs($venue->number())[0][1]);
    }

    public function test_a_changed_town_asks_with_the_street_the_card_holds(): void
    {
        $venue = $this->venueAtKriensCentre();
        $this->dispatch($this->command($venue, ['street', 'lat', 'lng'], street: self::STREET, lat: self::LUZERN_LAT, lng: self::LUZERN_LNG));
        SwisstopoSearchResponses::reset();
        SwisstopoSearchResponses::answer('Sonnenbergstrasse 12 6005 Luzern', 47.04501, 8.30777);

        $this->dispatch($this->command($this->reload($venue), ['town'], town: '6005 Luzern'));

        $saved = $this->reload($venue);
        self::assertSame(['Sonnenbergstrasse 12 6005 Luzern'], SwisstopoSearchResponses::requested());
        self::assertSame('Luzern', $saved->town()?->name());
        self::assertSame('6005', $saved->zip());
        self::assertSame(47.04501, $saved->lat());
        self::assertSame(8.30777, $saved->lng());
        self::assertFalse($saved->coordinatesFromTown());
    }

    public function test_an_address_swisstopo_does_not_find_takes_the_town_centre(): void
    {
        $venue = $this->venueAtKriensCentre();
        $this->dispatch($this->command($venue, ['lat', 'lng'], lat: self::LUZERN_LAT, lng: self::LUZERN_LNG));
        self::assertFalse($this->reload($venue)->coordinatesFromTown());

        $this->dispatch($this->command($this->reload($venue), ['street'], street: self::STREET));

        $saved = $this->reload($venue);
        $kriens = DetailVenues::town('Kriens');
        self::assertSame([self::SEARCH_TEXT], SwisstopoSearchResponses::requested());
        self::assertSame($kriens->lat(), $saved->lat());
        self::assertSame($kriens->lng(), $saved->lng());
        self::assertTrue($saved->coordinatesFromTown());
        self::assertSame(self::STREET, $saved->street());
        self::assertSame([...$this->nearest(TransportKind::Station, $kriens->lat(), $kriens->lng()), false], $this->storedPairs($venue->number())[0]);
    }

    public function test_a_moved_pin_wins_over_a_changed_street_and_asks_nothing(): void
    {
        $venue = $this->venueAtKriensCentre();
        SwisstopoSearchResponses::answer(self::SEARCH_TEXT, self::HIT_LAT, self::HIT_LNG);

        $this->dispatch($this->command($venue, ['street', 'lat', 'lng'], street: self::STREET, lat: self::KRIENS_LAT, lng: self::KRIENS_LNG));

        $saved = $this->reload($venue);
        self::assertSame([], SwisstopoSearchResponses::requested());
        self::assertSame(self::KRIENS_LAT, $saved->lat());
        self::assertSame(self::KRIENS_LNG, $saved->lng());
        self::assertFalse($saved->coordinatesFromTown());
    }

    public function test_the_town_centre_button_asks_nothing(): void
    {
        $venue = $this->venueAtKriensCentre();
        $this->dispatch($this->command($venue, ['lat', 'lng'], lat: self::KRIENS_LAT, lng: self::KRIENS_LNG));
        SwisstopoSearchResponses::answer(self::SEARCH_TEXT, self::HIT_LAT, self::HIT_LNG);

        $this->dispatch($this->command($this->reload($venue), ['street', 'lat', 'lng'], street: self::STREET, useTownCentre: true));

        $saved = $this->reload($venue);
        $kriens = DetailVenues::town('Kriens');
        self::assertSame([], SwisstopoSearchResponses::requested());
        self::assertSame($kriens->lat(), $saved->lat());
        self::assertTrue($saved->coordinatesFromTown());
    }

    public function test_an_emptied_street_asks_nothing(): void
    {
        $venue = $this->venueAtKriensCentre();
        $this->dispatch($this->command($venue, ['street', 'lat', 'lng'], street: self::STREET, lat: self::KRIENS_LAT, lng: self::KRIENS_LNG));

        $this->dispatch($this->command($this->reload($venue), ['street'], street: ''));

        $saved = $this->reload($venue);
        self::assertSame([], SwisstopoSearchResponses::requested());
        self::assertSame(self::KRIENS_LAT, $saved->lat());
        self::assertFalse($saved->coordinatesFromTown());
    }

    public function test_without_a_street_a_town_centre_pin_follows_the_town(): void
    {
        $venue = $this->venueAtKriensCentre();
        self::assertNull($venue->street());

        $this->dispatch($this->command($venue, ['town'], town: '6005 Luzern'));

        $saved = $this->reload($venue);
        $luzern = DetailVenues::town('Luzern');
        self::assertSame([], SwisstopoSearchResponses::requested());
        self::assertSame('Luzern', $saved->town()?->name());
        self::assertSame($luzern->lat(), $saved->lat());
        self::assertSame($luzern->lng(), $saved->lng());
        self::assertTrue($saved->coordinatesFromTown());
        self::assertSame([...$this->nearest(TransportKind::Station, $luzern->lat(), $luzern->lng()), false], $this->storedPairs($venue->number())[0]);
    }

    public function test_without_a_street_a_pin_set_by_hand_stays(): void
    {
        $venue = $this->venueAtKriensCentre();
        $this->dispatch($this->command($venue, ['lat', 'lng'], lat: self::KRIENS_LAT, lng: self::KRIENS_LNG));

        $this->dispatch($this->command($this->reload($venue), ['town'], town: '6005 Luzern'));

        $saved = $this->reload($venue);
        self::assertSame([], SwisstopoSearchResponses::requested());
        self::assertSame('Luzern', $saved->town()?->name());
        self::assertSame(self::KRIENS_LAT, $saved->lat());
        self::assertSame(self::KRIENS_LNG, $saved->lng());
        self::assertFalse($saved->coordinatesFromTown());
    }

    /**
     * A venue in Kriens at its town centre, put there by the button, which asks nothing.
     */
    private function venueAtKriensCentre(): Venue
    {
        $venue = $this->venueAtPin(self::LUZERN_LAT, self::LUZERN_LNG);
        $this->dispatch($this->command($venue, ['town'], town: self::KRIENS, useTownCentre: true));
        self::assertSame([], SwisstopoSearchResponses::requested());
        $saved = $this->reload($venue);
        self::assertTrue($saved->coordinatesFromTown());
        self::assertSame('lu', $saved->canton()?->code());

        return $saved;
    }

    /**
     * The card as loaded from the venue, with the given fields changed.
     *
     * @param list<string> $changed
     */
    private function command(
        Venue $venue,
        array $changed,
        ?string $town = null,
        ?string $street = null,
        ?float $lat = null,
        ?float $lng = null,
        bool $useTownCentre = false,
    ): RelocateVenue {
        $km = static fn (?float $value): ?string => null === $value ? null : \sprintf('%.1f', $value);
        $townText = null === $venue->town() ? null : $venue->zip().' '.$venue->town()->name();

        return new RelocateVenue(
            $venue->number(),
            $this->token($venue),
            $changed,
            $town ?? $townText,
            null,
            $street ?? $venue->street(),
            $lat ?? $venue->lat(),
            $lng ?? $venue->lng(),
            $km($venue->distanceStationKm()),
            $venue->stationName(),
            $km($venue->distanceHighwayKm()),
            $venue->highwayName(),
            $km($venue->distanceAirportKm()),
            $venue->airportName(),
            [],
            $useTownCentre,
        );
    }
}
