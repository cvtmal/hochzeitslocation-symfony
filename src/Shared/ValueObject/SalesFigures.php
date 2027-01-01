<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * Deal money in Rappen. Won is sold, not necessarily paid: what was paid is in the invoices (`Billing`).
 */
final readonly class SalesFigures
{
    public function __construct(
        public int $wonThisYear,
        public int $wonThisMonth,
        public int $open,
        public int $dealsWonThisYear,
    ) {
    }
}
