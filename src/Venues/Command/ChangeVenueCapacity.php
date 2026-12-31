<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The manager's capacity card (#44, POR-8; all four numbers since #90): minimum, ideal range and maximum, the same
 * columns as staff's ChangeVenueBasics.
 */
final readonly class ChangeVenueCapacity implements AuditableCommand
{
    /**
     * @param list<string> $changedFields
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public ?int $capacityMin,
        public ?int $capacityIdealMin,
        public ?int $capacityIdealMax,
        public int $capacityMax,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('venue', (string) $this->venueNumber);
    }

    public function auditSummary(): array
    {
        return ['changed' => $this->changedFields];
    }
}
