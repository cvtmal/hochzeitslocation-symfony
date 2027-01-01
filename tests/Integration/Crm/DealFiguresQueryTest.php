<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\ReadModel\DealFigures;
use App\Crm\ReadModel\DealFiguresQuery;
use App\Factory\DealFactory;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * Today is 15 December 2026 in Zurich. A row reads: package, won this month (Rappen, deals), won this year (Rappen,
 * deals), open (Rappen, deals).
 */
final class DealFiguresQueryTest extends KernelTestCase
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
        $this->connection->executeStatement('DELETE FROM crm_deals');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_won_deals_count_in_the_month_and_the_year_they_were_closed(): void
    {
        $this->deal(Package::Premium, 250_000, 'won', '2026-12-10 10:00');
        $this->deal(Package::Premium, 120_050, 'won', '2026-03-05 10:00');
        $this->deal(Package::Premium, 9_900_000, 'won', '2025-11-20 10:00');
        $this->deal(Package::Standard, 90_000, 'won', '2026-12-14 10:00');

        self::assertSame([
            ['premium', 250_000, 1, 370_050, 2, 0, 0],
            ['standard', 90_000, 1, 90_000, 1, 0, 0],
            [null, 0, 0, 0, 0, 0, 0],
        ], $this->rows());
    }

    public function test_month_and_year_begin_at_midnight_in_zurich(): void
    {
        // 1 January 2026, 00:30 in Zurich, and an hour before it.
        $this->deal(Package::Standard, 10_000, 'won', '2025-12-31 23:30');
        $this->deal(Package::Standard, 9_900_000, 'won', '2025-12-31 22:30');
        // 1 December 2026, 00:30 in Zurich, and an hour before it.
        $this->deal(Package::Standard, 3_000, 'won', '2026-11-30 23:30');
        $this->deal(Package::Standard, 40_000, 'won', '2026-11-30 22:30');

        self::assertSame([
            ['premium', 0, 0, 0, 0, 0, 0],
            ['standard', 3_000, 1, 53_000, 3, 0, 0],
            [null, 0, 0, 0, 0, 0, 0],
        ], $this->rows());
    }

    public function test_every_open_stage_is_in_the_pipeline_and_a_lost_deal_is_nowhere(): void
    {
        $this->deal(Package::Premium, 1_000, 'new', '2026-12-10 10:00');
        $this->deal(Package::Premium, 20_000, 'contacted', '2026-12-10 10:00');
        $this->deal(Package::Premium, 300_000, 'offer', '2025-06-01 10:00');
        $this->deal(Package::Premium, 4_000_000, 'negotiation', '2026-12-10 10:00');
        $this->deal(Package::Premium, 50_000_000, 'lost', '2026-12-10 10:00');
        $this->deal(Package::Standard, 50_000_000, 'lost', '2026-12-10 10:00');

        self::assertSame([
            ['premium', 0, 0, 0, 0, 4_321_000, 4],
            ['standard', 0, 0, 0, 0, 0, 0],
            [null, 0, 0, 0, 0, 0, 0],
        ], $this->rows());
    }

    public function test_a_deal_without_an_amount_adds_nothing_to_the_sum_and_one_to_the_count(): void
    {
        $this->deal(Package::Premium, null, 'won', '2026-12-10 10:00');
        $this->deal(Package::Standard, null, 'won', '2026-12-10 10:00');
        $this->deal(Package::Standard, 90_000, 'won', '2026-12-10 10:00');
        $this->deal(Package::Standard, null, 'offer', '2026-12-10 10:00');

        self::assertSame([
            ['premium', 0, 1, 0, 1, 0, 0],
            ['standard', 90_000, 2, 90_000, 2, 0, 1],
            [null, 0, 0, 0, 0, 0, 0],
        ], $this->rows());
    }

    public function test_deals_without_a_package_are_the_third_row(): void
    {
        $this->deal(null, 70_000, 'won', '2026-12-10 10:00');
        $this->deal(null, 800, 'won', '2026-02-10 10:00');
        $this->deal(null, 5_000, 'offer', '2026-12-10 10:00');

        self::assertSame([
            ['premium', 0, 0, 0, 0, 0, 0],
            ['standard', 0, 0, 0, 0, 0, 0],
            [null, 70_000, 1, 70_800, 2, 5_000, 1],
        ], $this->rows());
    }

    public function test_without_deals_there_are_three_rows_of_zeros(): void
    {
        self::assertSame([
            ['premium', 0, 0, 0, 0, 0, 0],
            ['standard', 0, 0, 0, 0, 0, 0],
            [null, 0, 0, 0, 0, 0, 0],
        ], $this->rows());
    }

    /**
     * @return list<array{?string, int, int, int, int, int, int}>
     */
    private function rows(): array
    {
        $today = new \DateTimeImmutable('2026-12-15 03:15', new \DateTimeZone('Europe/Zurich'));

        return array_map(static fn (DealFigures $row): array => [
            $row->package?->value,
            $row->wonMonthRappen,
            $row->wonMonthCount,
            $row->wonYearRappen,
            $row->wonYearCount,
            $row->openRappen,
            $row->openCount,
        ], (new DealFiguresQuery($this->connection))->byPackage($today));
    }

    /**
     * @param string $at the moment of the last stage change, in UTC; a closed stage keeps it as `closed_at`
     */
    private function deal(?Package $package, ?int $rappen, string $stage, string $at): void
    {
        DealFactory::new()
            ->inStage($stage, new \DateTimeImmutable($at, new \DateTimeZone('UTC')))
            ->create(['package' => $package, 'amountRappen' => $rappen]);
    }
}
