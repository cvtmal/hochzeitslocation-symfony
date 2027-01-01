<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\Initials;
use App\Crm\ValueObject\LostReason;
use App\Venues\ValueObject\Package;

/**
 * A deal on the board. `closedOn` is the Zurich day it was won or lost, the task its earliest open one, and the days in
 * the stage are counted on Zurich's calendar.
 */
final readonly class DealBoardCard
{
    public function __construct(
        public string $id,
        public string $companyName,
        public ?Package $package,
        public ?int $amountRappen,
        public ?string $expectedCloseOn,
        public bool $closeOverdue,
        public ?string $closedOn,
        public ?LostReason $lostReason,
        public ?string $ownerName,
        public ?string $taskTitle,
        public ?string $taskDueOn,
        public bool $taskOverdue,
        public int $daysInStage,
    ) {
    }

    public function ownerInitials(): ?string
    {
        return null === $this->ownerName ? null : Initials::person($this->ownerName);
    }
}
