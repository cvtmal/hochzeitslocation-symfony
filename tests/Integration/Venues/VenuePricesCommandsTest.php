<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\ChangeVenuePrices;
use App\Venues\Exception\StaleEdit;
use App\Venues\ValueObject\PriceLevel;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * ChangeVenuePrices of #70 through command.bus against app_test in a rolled-back transaction: the
 * amounts in Rappen, the price level derived from the menu price (P1: a hand-set level counts only
 * without one), the Saalmiete range rule, the stale token, the listings purge and the audit row.
 */
final class VenuePricesCommandsTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_a_menu_price_sets_the_level_stores_the_amounts_and_purges_the_listings(): void
    {
        $venue = VenueFactory::createOne();
        $this->ageVenue($venue);
        $token = $this->token($venue);

        $this->dispatch(new ChangeVenuePrices($venue->number(), $token, ['menuFrom', 'roomRentFrom'], 150_000_00, 300_000_00, 150_00, 5_000_00, null, null));

        $saved = $this->reload($venue);
        self::assertSame(PriceLevel::Medium, $saved->priceLevel());
        self::assertSame([150_000_00, 300_000_00, 150_00, 5_000_00], [$saved->roomRentFromRappen(), $saved->roomRentToRappen(), $saved->menuFromRappen(), $saved->minimumSpendRappen()]);
        self::assertNotNull($saved->cmsEditedAt());
        self::assertNotSame($token, $this->token($venue));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);
        self::assertEquals(
            [['command' => ChangeVenuePrices::class, 'changes' => ['changed' => ['menuFrom', 'roomRentFrom']]]],
            $this->auditRows($venue->number()),
        );
    }

    public function test_the_external_caterer_fee_is_stored_and_cleared(): void
    {
        $venue = VenueFactory::createOne();

        $this->dispatch(new ChangeVenuePrices($venue->number(), $this->token($venue), ['externalCatererFee'], null, null, null, null, null, 25_000_00));

        self::assertSame(25_000_00, $this->reload($venue)->externalCatererFeeRappen());
        self::assertEquals(
            [['command' => ChangeVenuePrices::class, 'changes' => ['changed' => ['externalCatererFee']]]],
            $this->auditRows($venue->number()),
        );

        $this->dispatch(new ChangeVenuePrices($venue->number(), $this->token($venue), ['externalCatererFee'], null, null, null, null, null, null));

        self::assertNull($this->reload($venue)->externalCatererFeeRappen());
    }

    /**
     * @return iterable<string, array{int, PriceLevel}>
     */
    public static function menuPrices(): iterable
    {
        yield 'CHF 119' => [119_00, PriceLevel::Moderate];
        yield 'CHF 201' => [201_00, PriceLevel::Exclusive];
    }

    #[DataProvider('menuPrices')]
    public function test_the_menu_price_decides_the_level(int $menuFromRappen, PriceLevel $expected): void
    {
        $venue = VenueFactory::createOne();

        $this->dispatch(new ChangeVenuePrices($venue->number(), $this->token($venue), ['menuFrom'], null, null, $menuFromRappen, null, null, null));

        self::assertSame($expected, $this->reload($venue)->priceLevel());
    }

    public function test_without_a_menu_price_the_hand_set_level_is_kept(): void
    {
        $venue = VenueFactory::createOne();

        $this->dispatch(new ChangeVenuePrices($venue->number(), $this->token($venue), ['priceLevel'], null, null, null, null, PriceLevel::Exclusive, null));

        $saved = $this->reload($venue);
        self::assertSame(PriceLevel::Exclusive, $saved->priceLevel());
        self::assertNull($saved->menuFromRappen());
    }

    public function test_a_hand_set_level_next_to_a_menu_price_is_ignored(): void
    {
        $venue = VenueFactory::createOne();

        $this->dispatch(new ChangeVenuePrices($venue->number(), $this->token($venue), ['menuFrom', 'priceLevel'], null, null, 95_00, null, PriceLevel::Exclusive, null));

        self::assertSame(PriceLevel::Moderate, $this->reload($venue)->priceLevel());
    }

    public function test_change_price_level_cannot_override_a_menu_price(): void
    {
        $venue = VenueFactory::new()->withPrices(150)->create();
        $entity = $this->reload($venue);
        self::assertSame(PriceLevel::Medium, $entity->priceLevel());

        $entity->changePriceLevel(PriceLevel::Exclusive);
        $this->em->flush();

        self::assertSame(PriceLevel::Medium, $this->reload($venue)->priceLevel());
    }

    public function test_a_room_rent_to_below_from_is_refused_and_nothing_is_stored(): void
    {
        $venue = VenueFactory::createOne();
        $token = $this->token($venue);

        $violation = $this->violation(new ChangeVenuePrices($venue->number(), $token, ['roomRentTo'], 3_000_00, 2_000_00, 150_00, null, null, null));

        self::assertSame('venue.error.room_rent_range', $violation->translationKey());
        self::assertSame('roomRentTo', $violation->field);
        $saved = $this->reload($venue);
        self::assertSame([null, null, null, null], [$saved->roomRentFromRappen(), $saved->roomRentToRappen(), $saved->menuFromRappen(), $saved->priceLevel()]);
        self::assertSame($token, $this->token($venue));
    }

    public function test_a_room_rent_to_without_from_is_refused(): void
    {
        $venue = VenueFactory::createOne();

        $violation = $this->violation(new ChangeVenuePrices($venue->number(), $this->token($venue), ['roomRentTo'], null, 2_000_00, null, null, null, null));

        self::assertSame('venue.error.room_rent_range', $violation->translationKey());
        self::assertNull($this->reload($venue)->roomRentToRappen());
    }

    public function test_a_stale_token_is_refused(): void
    {
        $venue = VenueFactory::createOne();
        $stale = (string) ((int) $this->token($venue) - 60);

        try {
            $this->dispatch(new ChangeVenuePrices($venue->number(), $stale, ['menuFrom'], null, null, 150_00, null, null, null));
            self::fail('The save should be refused as stale.');
        } catch (HandlerFailedException $failure) {
            self::assertCount(1, $failure->getWrappedExceptions(StaleEdit::class));
        }

        self::assertNull($this->reload($venue)->menuFromRappen());
        self::assertSame([], $this->auditRows($venue->number()));
    }

    public function test_the_database_refuses_a_menu_price_above_chf_10000(): void
    {
        $venue = VenueFactory::createOne();

        try {
            $this->connection->executeStatement('UPDATE venues SET menu_from_rappen = 1000001 WHERE number = ?', [$venue->number()]);
            self::fail('chk_venues_menu_from should refuse 1000001 Rappen.');
        } catch (DriverException $exception) {
            self::assertStringContainsString('"chk_venues_menu_from"', $exception->getMessage());
        }
    }
}
