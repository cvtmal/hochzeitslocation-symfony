<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * A user's open deals longest in their phase, and how many deals the user won this month.
 */
final readonly class MyDeals
{
    /**
     * @param list<OpenDealRow> $longest
     */
    public function __construct(
        public array $longest,
        public int $wonThisMonth,
    ) {
    }
}
