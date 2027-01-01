<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crm;

use App\Crm\Exception\InvalidContractLength;
use App\Crm\ValueObject\ContractPeriod;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * N12: the next period runs as long as the old one in calendar terms, so a day count does not drift over a leap year.
 * S39: an activated term ends on the start's day again, months later, clamped to the last day of a shorter month.
 * S41: a term rolls into one of the same number of months that starts on the old end.
 */
final class ContractPeriodTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, string, string, string}>
     */
    public static function periods(): iterable
    {
        yield 'a calendar year' => ['2026-01-01', '2026-12-31', '2027-01-01', '2027-12-31'];
        yield 'into a leap year' => ['2026-03-01', '2027-02-28', '2027-03-01', '2028-02-29'];
        yield 'out of a leap year' => ['2027-03-01', '2028-02-29', '2028-03-01', '2029-02-28'];
        yield 'a calendar year over a leap day' => ['2028-01-01', '2028-12-31', '2029-01-01', '2029-12-31'];
        yield 'six months' => ['2026-01-01', '2026-06-30', '2026-07-01', '2026-12-31'];
        yield 'no start is one year' => [null, '2026-12-31', '2027-01-01', '2027-12-31'];
        yield 'no start, into a leap year' => [null, '2027-02-28', '2027-03-01', '2028-02-29'];
    }

    #[DataProvider('periods')]
    public function test_the_next_period(?string $start, string $end, string $nextStart, string $nextEnd): void
    {
        $period = ContractPeriod::after(null === $start ? null : new \DateTimeImmutable($start), new \DateTimeImmutable($end));

        self::assertSame($nextStart, $period->start->format('Y-m-d'));
        self::assertSame($nextEnd, $period->end->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function lengths(): iterable
    {
        yield 'thirteen months (DM-6)' => ['2027-01-01', 13, '2028-02-01'];
        yield 'a year' => ['2027-01-01', 12, '2028-01-01'];
        yield 'the 31st into February' => ['2027-01-31', 1, '2027-02-28'];
        yield 'the 31st into a leap February' => ['2027-01-31', 13, '2028-02-29'];
        yield 'the 30th into a leap February' => ['2027-11-30', 3, '2028-02-29'];
        yield 'over the turn of the year' => ['2027-12-15', 1, '2028-01-15'];
        yield 'the longest' => ['2027-05-10', 60, '2032-05-10'];
    }

    #[DataProvider('lengths')]
    public function test_a_term_of_months(string $start, int $months, string $end): void
    {
        $period = ContractPeriod::ofMonths(new \DateTimeImmutable($start), $months);

        self::assertSame($start, $period->start->format('Y-m-d'));
        self::assertSame($end, $period->end->format('Y-m-d'));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedLengths(): iterable
    {
        yield 'no month' => [0];
        yield 'more than five years' => [61];
    }

    #[DataProvider('refusedLengths')]
    public function test_a_term_outside_the_range_is_refused(int $months): void
    {
        $this->expectException(InvalidContractLength::class);

        ContractPeriod::ofMonths(new \DateTimeImmutable('2027-01-01'), $months);
    }

    /**
     * @return iterable<string, array{?string, string, int, string}>
     */
    public static function rolls(): iterable
    {
        yield 'an older term that ends on the last day' => ['2026-01-01', '2026-12-31', 12, '2027-12-31'];
        yield 'an activated year' => ['2026-01-01', '2027-01-01', 12, '2028-01-01'];
        yield 'thirteen months (DM-6)' => ['2027-01-01', '2028-02-01', 13, '2029-03-01'];
        yield 'no start' => [null, '2027-02-15', 12, '2028-02-15'];
        yield 'a clamped month' => ['2027-01-31', '2027-02-28', 1, '2027-03-28'];
        yield 'a clamped half-year' => ['2026-08-31', '2027-02-28', 6, '2027-08-28'];
        yield 'one day' => ['2027-01-15', '2027-01-15', 1, '2027-02-15'];
        yield 'longer than an activation allows' => ['2020-03-01', '2026-03-01', 72, '2032-03-01'];
    }

    #[DataProvider('rolls')]
    public function test_the_term_a_contract_rolls_into(?string $start, string $end, int $months, string $nextEnd): void
    {
        $startOn = null === $start ? null : new \DateTimeImmutable($start);
        $endOn = new \DateTimeImmutable($end);

        self::assertSame($months, ContractPeriod::lengthInMonths($startOn, $endOn));
        $next = ContractPeriod::next($startOn, $endOn);
        self::assertSame([$end, $nextEnd], [$next->start->format('Y-m-d'), $next->end->format('Y-m-d')]);
    }

    public function test_the_length_of_an_activated_term_is_read_back(): void
    {
        $wrong = [];
        for ($day = new \DateTimeImmutable('2027-01-01'); $day->format('Y') < 2028; $day = $day->modify('+1 day')) {
            if ((int) $day->format('j') < 28) {
                continue;
            }
            for ($months = ContractPeriod::MIN_MONTHS; $months <= ContractPeriod::MAX_MONTHS; ++$months) {
                if ($months !== ContractPeriod::lengthInMonths($day, ContractPeriod::ofMonths($day, $months)->end)) {
                    $wrong[] = $day->format('Y-m-d').' + '.$months;
                }
            }
        }

        self::assertSame([], $wrong);
    }
}
