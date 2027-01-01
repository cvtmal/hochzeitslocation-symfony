<?php

declare(strict_types=1);

namespace App\Crm\Form;

use App\Venues\ValueObject\Package;

/**
 * What the board's dialog «Gewonnen» sends: `{"package", "amount", "expected"}` (S39). `expected` is the stage the card
 * showed (D17-b).
 */
final readonly class DealWin
{
    public function __construct(
        public Package $package,
        public int $amountRappen,
        public string $expected,
    ) {
    }
}
