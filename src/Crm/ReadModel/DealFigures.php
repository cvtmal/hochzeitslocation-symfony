<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * The deals of one package, or of none, in Rappen without VAT: never add these to the amounts of invoices, which
 * include it.
 */
final readonly class DealFigures
{
    public function __construct(
        public ?Package $package,
        public int $wonMonthRappen,
        public int $wonMonthCount,
        public int $wonYearRappen,
        public int $wonYearCount,
        public int $openRappen,
        public int $openCount,
    ) {
    }
}
