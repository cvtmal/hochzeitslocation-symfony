<?php

declare(strict_types=1);

namespace App\Tests\Integration\Stats;

use App\Crm\ReadModel\SalesFiguresQuery;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Stats\ReadModel\PublishedVenuesQuery;
use App\Stats\ReadModel\SiteStatsQuery;
use App\Stats\SalesBoard;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

final class SalesBoardTest extends KernelTestCase
{
    use Factories;

    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->connection->executeStatement('DELETE FROM stats_daily');
        $this->connection->executeStatement('DELETE FROM crm_deals');
        $this->connection->executeStatement("UPDATE venues SET status = 'unpublished'");
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_the_loop_shows_the_overview_the_details_and_jokes_in_between(): void
    {
        $number = VenueFactory::new()->package(Package::Premium)->create(['name' => 'Schlösschen Übersee am Zürichsee'])->number();
        VenueFactory::new()->package(Package::Standard)->create();
        // A package the venue was given is no sale: it counts as «Zugeteilt», not as Premium or Standard (issue #23).
        VenueFactory::new()->grantedPackage(Package::Premium)->create();
        VenueFactory::new()->grantedPackage(Package::Standard)->create();
        VenueFactory::createOne();
        VenueFactory::new()->package(Package::Premium)->create(['status' => VenueStatus::Unpublished]);
        $this->connection->executeStatement("UPDATE venues SET created_at = '2026-12-01 10:00+00' WHERE number = ?", [$number]);
        $this->connection->executeStatement("UPDATE venues SET created_at = '2026-11-01 10:00+00' WHERE number <> ?", [$number]);
        $this->deal(65_050, 'won', '2026-12-01 00:00');
        $this->deal(2_500_000, 'won', '2026-01-01 00:00');
        $this->deal(9_900_000, 'won', '2025-12-31 23:59');
        $this->deal(9_900_000, 'lost', '2026-12-01 10:00');
        $this->deal(90_000, 'offer', '2026-12-01 10:00');
        $this->deal(null, 'won', '2026-12-01 10:00');
        $this->stat('2026-12-14', $number, 'detail_view', 300);
        $this->stat('2026-12-09', $number, 'detail_view', 1000);
        $this->stat('2026-12-08', $number, 'detail_view', 10);
        $this->stat('2025-12-16', $number, 'detail_view', 1000);
        $this->stat('2025-12-15', $number, 'detail_view', 5000);
        $this->stat('2026-12-14', $number, 'inquiry', 14);

        $screens = $this->screens('2026-12-15 03:15');

        self::assertCount(9, $screens);
        self::assertSame([
            ' HOCHZEITSLOCATION.CH ',
            '                      ',
            ' 🟦 LOCATIONS        5 ',
            " 🟨 KLICKS       2'310 ",
            ' 🟧 ANFRAGEN        14 ',
            " 🟩 2026    CHF 25'650 ",
            '                      ',
        ], $screens[0]);
        self::assertSame([
            '🟦🟦🟦🟦🟦 LOCATIONS  🟦🟦🟦🟦🟦',
            '                      ',
            ' PREMIUM            1 ',
            ' STANDARD           1 ',
            ' ZUGETEILT          2 ',
            ' GRATIS             1 ',
            ' NEU IN 30 TAGEN    1 ',
        ], $screens[2]);
        self::assertSame([
            '🟨🟨🟨🟨🟨🟨🟨 KLICKS 🟨🟨🟨🟨🟨🟨🟨',
            '                      ',
            ' GESTERN          300 ',
            " 7 TAGE         1'300 ",
            " 30 TAGE        1'310 ",
            " 365 TAGE       2'310 ",
            '                      ',
        ], $screens[3]);
        self::assertSame('🟨🟨🟨 TOP 5 IM MONAT 🟨🟨🟨', $screens[4][0]);
        self::assertSame(" 1 SCHLOESSCHEN 1'310 ", $screens[4][2]);
        self::assertSame(' GESTERN           14 ', $screens[6][2]);
        self::assertSame([
            '🟩🟩🟩🟩🟩🟩🟩 UMSATZ 🟩🟩🟩🟩🟩🟩🟩',
            '                      ',
            " 2026      CHF 25'650 ",
            ' DEZEMBER     CHF 650 ',
            ' OFFEN        CHF 900 ',
            ' DEALS 2026         3 ',
            '                      ',
        ], $screens[7]);
        foreach ([1, 5, 8] as $joke) {
            self::assertStringStartsWith('🟥🟧🟨🟩🟦🟪', $screens[$joke][0]);
        }
        self::assertAllFitTheBoard($screens);
    }

    public function test_without_figures_there_is_no_top_screen_and_the_money_is_zero(): void
    {
        $screens = $this->screens('2027-03-01 00:15');

        self::assertCount(8, $screens);
        self::assertSame(' 🟩 2027         CHF 0 ', $screens[0][5]);
        self::assertSame(' MAERZ          CHF 0 ', $screens[6][3]);
    }

    public function test_every_joke_exists_and_fits(): void
    {
        $jokes = [];
        foreach (['01', '02', '03', '04'] as $day) {
            $screens = $this->screens("2026-12-{$day} 03:15");
            self::assertAllFitTheBoard($screens);
            foreach ([1, 4, 7] as $index) {
                $jokes[] = implode('', $screens[$index]);
            }
        }

        self::assertCount(SalesBoard::JOKES, array_unique($jokes));
        self::assertStringNotContainsString('BOARD.JOKE', implode('', $jokes));
    }

    /**
     * @param list<list<string>> $screens
     */
    private static function assertAllFitTheBoard(array $screens): void
    {
        foreach ($screens as $screen) {
            self::assertCount(7, $screen);
            foreach ($screen as $row) {
                self::assertMatchesRegularExpression('/\A[ -~🟥🟧🟨🟩🟦🟪⬜⬛]{22}\z/u', $row);
            }
        }
    }

    /**
     * @return list<list<string>>
     */
    private function screens(string $now): array
    {
        $translator = self::getContainer()->get(TranslatorInterface::class);
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return (new SalesBoard(
            new PublishedVenuesQuery($this->connection),
            new SiteStatsQuery($this->connection),
            new SalesFiguresQuery($this->connection),
            $translator,
            new MockClock(new \DateTimeImmutable($now, new \DateTimeZone('Europe/Zurich'))),
        ))->screens();
    }

    private function deal(?int $rappen, string $stage, string $closedAt): void
    {
        $at = new \DateTimeImmutable($closedAt, new \DateTimeZone('Europe/Zurich'));
        DealFactory::new()->inStage($stage, $at->setTimezone(new \DateTimeZone('UTC')))->create(['amountRappen' => $rappen]);
    }

    private function stat(string $day, int $number, string $metric, int $events): void
    {
        $this->connection->insert('stats_daily', [
            'day' => $day,
            'venue_number' => $number,
            'metric' => $metric,
            'events' => $events,
            'visitors' => 0,
        ]);
    }
}
