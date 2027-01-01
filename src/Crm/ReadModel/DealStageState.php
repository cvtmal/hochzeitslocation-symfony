<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * Where a deal stands: its stage, the Zurich day (`Y-m-d`) it was won or lost, and what it sells.
 */
final readonly class DealStageState
{
    public function __construct(
        public string $stage,
        public ?string $closedOn,
        public ?Package $package,
        public ?int $amountRappen,
    ) {
    }
}
