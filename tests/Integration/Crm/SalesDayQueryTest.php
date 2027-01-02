<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\Entity\AdminUser;
use App\Crm\Entity\Deal;
use App\Crm\ReadModel\DealTaskRow;
use App\Crm\ReadModel\OpenDealRow;
use App\Crm\ReadModel\SalesDayQuery;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\TaskFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * The sales person's day (S42): each figure against a hand count, for two users, and "today" and the month in Zurich.
 */
final class SalesDayQueryTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use RollsBackDatabase;

    public function test_each_figure_equals_the_hand_count_for_two_users(): void
    {
        self::mockTime('2026-12-15 10:00:00 UTC');
        $a = AdminUserFactory::createOne();
        $b = AdminUserFactory::createOne();
        $this->deal('A1', 'new', '2026-12-15 08:00', $a);
        $this->task($this->deal('A2', 'contacted', '2026-12-03 10:00', $a), $a, '2026-12-14');
        $this->task($this->deal('A3', 'offer', '2026-12-10 10:00', $a), $b, '2026-12-20');
        $this->task($this->deal('A4', 'offer', '2026-11-15 10:00', $a), $a, '2026-12-01', done: true);
        $this->task($this->deal('A5', 'won', '2026-12-02 10:00', $a), $a, '2026-12-15');
        $this->deal('A6', 'won', '2026-11-20 10:00', $a);
        $this->task($this->deal('A7', 'lost', '2026-12-05 10:00', $a), $a, '2026-12-01');
        $this->task($this->deal('B1', 'contacted', '2026-12-14 10:00', $b), $a, '2026-12-16');
        $this->deal('B2', 'new', '2026-12-08 10:00', $b);
        $this->task($this->deal('B3', 'won', '2026-12-01 10:00', $b), $b, '2026-12-13');
        $this->deal('B4', 'won', '2026-12-14 10:00', $b);
        // Nobody's: the open deal and the task are in both lists, the won one in no figure.
        $this->deal('O1', 'new', '2026-12-01 10:00', null);
        $this->task($this->deal('O2', 'won', '2026-12-02 10:00', null), null, '2026-12-12');
        TaskFactory::createOne(['assignee' => $a, 'company' => CompanyFactory::createOne(), 'dueOn' => new \DateTimeImmutable('2026-12-10')]);

        $query = $this->query();

        $due = $query->dueTasks($a->id(), 5);
        self::assertSame(['A7' => '2026-12-01', 'O2' => '2026-12-12', 'A2' => '2026-12-14', 'A5' => '2026-12-15'], array_column($due->rows, 'dueOn', 'companyName'));
        self::assertSame(4, $due->total);
        $due = $query->dueTasks($b->id(), 5);
        self::assertSame(['O2', 'B3'], $this->companies($due->rows));
        self::assertSame(2, $due->total);

        $without = $query->withoutOpenTask($a->id(), 5);
        self::assertSame(['A4', 'O1', 'A1'], $this->companies($without->rows));
        self::assertSame(3, $without->total);
        $without = $query->withoutOpenTask($b->id(), 5);
        self::assertSame(['O1', 'B2'], $this->companies($without->rows));
        self::assertSame(2, $without->total);

        $own = $query->ownDeals($a->id(), 5);
        self::assertSame(['A4' => 30, 'O1' => 14, 'A2' => 12, 'A3' => 5, 'A1' => 0], array_column($own->longest, 'daysInStage', 'companyName'));
        self::assertSame(1, $own->wonThisMonth);
        $own = $query->ownDeals($b->id(), 5);
        self::assertSame(['O1' => 14, 'B2' => 7, 'B1' => 1], array_column($own->longest, 'daysInStage', 'companyName'));
        self::assertSame(2, $own->wonThisMonth);
    }

    public function test_day_and_month_turn_at_midnight_in_zurich(): void
    {
        self::mockTime('2026-12-31 23:30:00 UTC'); // 1 January 2027 in Zurich.
        $me = AdminUserFactory::createOne();
        $deal = $this->deal('Gestern', 'new', '2026-12-31 22:50', $me);
        $this->deal('Heute', 'new', '2026-12-31 23:10', $me);
        $this->deal('Dezember', 'won', '2026-12-31 22:50', $me);
        $this->deal('Januar', 'won', '2026-12-31 23:10', $me);
        $this->task($deal, $me, '2027-01-01');
        $this->task($deal, $me, '2027-01-02');

        $own = $this->query()->ownDeals($me->id(), 5);

        self::assertSame(['Gestern' => 1, 'Heute' => 0], array_column($own->longest, 'daysInStage', 'companyName'));
        self::assertSame(1, $own->wonThisMonth);
        self::assertSame(['2027-01-01'], array_column($this->query()->dueTasks($me->id(), 5)->rows, 'dueOn'));
    }

    public function test_five_rows_and_the_total_of_six(): void
    {
        self::mockTime('2026-12-15 10:00:00 UTC');
        $me = AdminUserFactory::createOne();
        foreach (range(1, 6) as $number) {
            $this->deal('Ohne '.$number, 'new', '2026-12-01 10:00', $me);
            $this->task($this->deal('Mit '.$number, 'new', '2026-12-01 10:00', null), $me, '2026-12-14');
        }

        $without = $this->query()->withoutOpenTask($me->id(), 5);
        $due = $this->query()->dueTasks($me->id(), 5);

        self::assertCount(5, $without->rows);
        self::assertSame(6, $without->total);
        self::assertCount(5, $due->rows);
        self::assertSame(6, $due->total);
        self::assertCount(5, $this->query()->ownDeals($me->id(), 5)->longest);
    }

    public function test_a_user_with_nothing_has_zeros(): void
    {
        $me = AdminUserFactory::createOne();

        $due = $this->query()->dueTasks($me->id(), 5);
        $without = $this->query()->withoutOpenTask($me->id(), 5);
        $own = $this->query()->ownDeals($me->id(), 5);

        self::assertSame([[], 0], [$due->rows, $due->total]);
        self::assertSame([[], 0], [$without->rows, $without->total]);
        self::assertSame([[], 0], [$own->longest, $own->wonThisMonth]);
    }

    private function deal(string $company, string $stage, string $enteredUtc, ?AdminUser $owner): Deal
    {
        return DealFactory::new()
            ->inStage($stage, new \DateTimeImmutable($enteredUtc.' UTC'))
            ->create(['company' => CompanyFactory::createOne(['name' => $company]), 'owner' => $owner]);
    }

    private function task(Deal $deal, ?AdminUser $assignee, string $dueOn, bool $done = false): void
    {
        $task = TaskFactory::new();
        if ($done) {
            $task = $task->done(new \DateTimeImmutable('2026-12-01 10:00:00 UTC'));
        }
        $task->create(['deal' => $deal, 'assignee' => $assignee, 'dueOn' => new \DateTimeImmutable($dueOn)]);
    }

    /**
     * @param list<DealTaskRow>|list<OpenDealRow> $rows
     *
     * @return list<string>
     */
    private function companies(array $rows): array
    {
        return array_map(static fn (DealTaskRow|OpenDealRow $row): string => $row->companyName, $rows);
    }

    private function query(): SalesDayQuery
    {
        $query = self::getContainer()->get(SalesDayQuery::class);
        self::assertInstanceOf(SalesDayQuery::class, $query);

        return $query;
    }
}
