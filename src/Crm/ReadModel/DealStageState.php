<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * Where a deal stands: its stage and the Zurich day (`Y-m-d`) it was won or lost.
 */
final readonly class DealStageState
{
    public function __construct(
        public string $stage,
        public ?string $closedOn,
    ) {
    }
}
