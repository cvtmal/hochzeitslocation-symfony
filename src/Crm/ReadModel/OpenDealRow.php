<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * An open deal in a dashboard list. `daysInStage` is null where the list does not show the days.
 */
final readonly class OpenDealRow
{
    public function __construct(
        public string $dealId,
        public string $dealName,
        public string $companyName,
        public string $stage,
        public ?int $daysInStage = null,
    ) {
    }
}
