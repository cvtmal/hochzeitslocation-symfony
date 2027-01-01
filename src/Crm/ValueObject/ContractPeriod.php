<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

use App\Crm\Exception\InvalidContractLength;

/**
 * The three ways to a contract's days.
 *
 * `ofMonths()` is the activation's (S39): the end is the start's day again, months later, and a day that the last month
 * does not have becomes its last one. 2027-01-01 and 13 months end on 2028-02-01.
 *
 * `after()` is the next period of a renewal (N12), where the end is the last day of the contract. It starts the day after the old end and runs as long as the old one, as
 * a calendar length, so whole years and months survive a leap year: `2026-03-01…2027-02-28` becomes
 * `2027-03-01…2028-02-29`. Without a start the old period counts as one year.
 *
 * `next()` is the term a contract rolls into (S41): it starts on the day the old one ends and runs as many months, of
 * any number. Activated terms and older ones, whose end is the last day before the same date, give the same length.
 */
final readonly class ContractPeriod
{
    public const int MIN_MONTHS = 1;
    public const int MAX_MONTHS = 60;
    public const int DEFAULT_MONTHS = 12;

    private function __construct(
        public \DateTimeImmutable $start,
        public \DateTimeImmutable $end,
    ) {
    }

    public static function ofMonths(\DateTimeImmutable $start, int $months): self
    {
        if ($months < self::MIN_MONTHS || $months > self::MAX_MONTHS) {
            throw InvalidContractLength::ofMonths($months);
        }

        return new self($start, self::plusMonths($start, $months));
    }

    public static function after(?\DateTimeImmutable $start, \DateTimeImmutable $end): self
    {
        $next = $end->modify('+1 day');
        $length = null === $start ? new \DateInterval('P1Y') : $start->diff($next);

        return new self($next, $next->add($length)->modify('-1 day'));
    }

    public static function next(?\DateTimeImmutable $start, \DateTimeImmutable $end): self
    {
        return new self($end, self::plusMonths($end, self::lengthInMonths($start, $end)));
    }

    /**
     * The whole months of a term, at least one, and a year without a start. Not `diff()`: it counts a month too few where
     * `ofMonths()` clamped the end (2026-08-31 to 2027-02-28 is six months).
     */
    public static function lengthInMonths(?\DateTimeImmutable $start, \DateTimeImmutable $end): int
    {
        if (null === $start) {
            return self::DEFAULT_MONTHS;
        }
        $after = $end->modify('+1 day');
        $months = 12 * ((int) $after->format('Y') - (int) $start->format('Y')) + (int) $after->format('n') - (int) $start->format('n');

        return max(self::MIN_MONTHS, self::plusMonths($start, $months) > $after ? $months - 1 : $months);
    }

    private static function plusMonths(\DateTimeImmutable $day, int $months): \DateTimeImmutable
    {
        // From the first of the month, because "+1 month" on a 31st runs over into the month after.
        $first = $day->modify('first day of this month')->modify(\sprintf('%+d months', $months));

        return $first->setDate((int) $first->format('Y'), (int) $first->format('n'), min((int) $day->format('j'), (int) $first->format('t')));
    }
}
