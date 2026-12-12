<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\ReadModel\TownLocator;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\ReadModel\VenueOutsideCanton;
use App\Venues\ReadModel\VenuePlaceGap;
use App\Venues\ReadModel\VenuePlaceGaps;
use App\Venues\ReadModel\VenueWithoutCoordinates;
use App\Venues\ValueObject\TownText;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The place report's lists (#60) against app_test with the real towns, in a rolled-back transaction: published
 * venues without a town, without coordinates, and with a pin whose nearest town is in another canton or
 * further than 20 km away.
 */
final class VenuePlaceGapsTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_a_published_venue_without_a_place_has_no_town_and_an_unpublished_one_is_not_listed(): void
    {
        $published = DetailVenues::withoutPlace();
        $unpublished = VenueFactory::new()->withoutLocation()->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $unpublished, 'slug' => 'ohne-ort-offline']);
        $withTown = DetailVenues::minimal();

        $gaps = $this->byNumber($this->gaps()->withoutTown());

        self::assertEquals(new VenuePlaceGap($published->number(), 'Wiesenhof Ohne Ort'), $gaps[$published->number()] ?? null);
        self::assertArrayNotHasKey($unpublished->number(), $gaps);
        self::assertArrayNotHasKey($withTown->number(), $gaps);
        self::assertSame($this->sorted(array_keys($gaps)), array_keys($gaps), 'by number');
    }

    public function test_a_venue_with_a_town_and_no_coordinates_is_listed_with_its_town_text(): void
    {
        $venue = DetailVenues::minimal();
        $zip = $venue->zip();
        self::assertIsString($zip);
        $withPin = DetailVenues::inCantonWithPin('47.3769', '8.5417');
        $this->connection->executeStatement('UPDATE venues SET lat = NULL, lng = NULL WHERE number = ?', [$venue->number()]);
        $this->em->clear();
        $loadedAt = (string) $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM venues WHERE number = ?', [$venue->number()]);

        $gaps = $this->byNumber($this->gaps()->withoutCoordinates());

        self::assertEquals(
            new VenueWithoutCoordinates($venue->number(), 'Gartenhaus Minimal', $loadedAt, TownText::format($zip, 'Bern'), 'be', null, null, null, null, null, null, null),
            $gaps[$venue->number()] ?? null,
        );
        self::assertArrayNotHasKey($withPin->number(), $gaps);
    }

    public function test_a_venue_without_a_town_and_coordinates_has_no_town_text(): void
    {
        $venue = DetailVenues::inCantonOnly(cantonCode: 'sz');

        $gap = $this->byNumber($this->gaps()->withoutCoordinates())[$venue->number()] ?? null;

        self::assertInstanceOf(VenueWithoutCoordinates::class, $gap);
        self::assertNull($gap->town);
        self::assertSame('sz', $gap->cantonCode);
    }

    public function test_a_pin_in_another_canton_is_listed_with_the_nearest_town(): void
    {
        $inBern = DetailVenues::inCantonWithPin('46.948', '7.447', 'pin-in-bern', 'Pin In Bern', 'zh');
        $inZuerich = DetailVenues::inCantonWithPin('47.3769', '8.5417', 'pin-in-zuerich', 'Pin In Zürich', 'zh');

        $gaps = $this->byNumber($this->gaps()->outsideCanton());

        $gap = $gaps[$inBern->number()] ?? null;
        self::assertInstanceOf(VenueOutsideCanton::class, $gap);
        self::assertSame(['Pin In Bern', 'zh', 'be'], [$gap->name, $gap->cantonCode, $gap->nearestCantonCode]);
        self::assertIsString($gap->nearestTown);
        self::assertMatchesRegularExpression('/\A\d{4} \S/', $gap->nearestTown);
        self::assertIsFloat($gap->distanceKm);
        self::assertLessThan(20.0, $gap->distanceKm);
        self::assertArrayNotHasKey($inZuerich->number(), $gaps);
    }

    public function test_a_pin_far_from_every_town_is_listed_without_a_nearest_town(): void
    {
        $venue = DetailVenues::inCantonWithPin('45.85', '10.5', 'pin-im-nirgendwo', 'Pin Im Nirgendwo', 'gr');

        $gaps = $this->byNumber($this->gaps()->outsideCanton());

        self::assertEquals(new VenueOutsideCanton($venue->number(), 'Pin Im Nirgendwo', 'gr', null, null, null), $gaps[$venue->number()] ?? null);
    }

    private function gaps(): VenuePlaceGaps
    {
        return new VenuePlaceGaps($this->connection, new TownLocator($this->connection));
    }

    /**
     * @template T of VenuePlaceGap|VenueWithoutCoordinates|VenueOutsideCanton
     *
     * @param list<T> $gaps
     *
     * @return array<int, T> by venue number, in the list's order
     */
    private function byNumber(array $gaps): array
    {
        $byNumber = [];
        foreach ($gaps as $gap) {
            $byNumber[$gap->number] = $gap;
        }

        return $byNumber;
    }

    /**
     * @param list<int> $numbers
     *
     * @return list<int>
     */
    private function sorted(array $numbers): array
    {
        sort($numbers);

        return $numbers;
    }
}
