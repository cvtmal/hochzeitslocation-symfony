<?php

declare(strict_types=1);

namespace App\Shared\ValueObject;

/**
 * Deal money in Rappen. Won is sold, not necessarily paid: the app knows no payments.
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
