<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

use App\Crm\Exception\InvalidContractLength;

/**
 * The two ways to a contract's days.
 *
 * `ofMonths()` is the activation's (S39): the end is the start's day again, months later, and a day that the last month
 * does not have becomes its last one. 2027-01-01 and 13 months end on 2028-02-01.
 *
 * `after()` is the next period of a renewal (N12), where the end is the last day of the contract. It starts the day after the old end and runs as long as the old one, as
 * a calendar length, so whole years and months survive a leap year: `2026-03-01…2027-02-28` becomes
 * `2027-03-01…2028-02-29`. Without a start the old period counts as one year.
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

        // From the first of the month, because "+1 month" on a 31st runs over into the month after.
        $first = $start->modify('first day of this month')->modify(\sprintf('+%d months', $months));
        $day = min((int) $start->format('j'), (int) $first->format('t'));

        return new self($start, $first->setDate((int) $first->format('Y'), (int) $first->format('n'), $day));
    }

    public static function after(?\DateTimeImmutable $start, \DateTimeImmutable $end): self
    {
        $next = $end->modify('+1 day');
        $length = null === $start ? new \DateInterval('P1Y') : $start->diff($next);

        return new self($next, $next->add($length)->modify('-1 day'));
    }
}
