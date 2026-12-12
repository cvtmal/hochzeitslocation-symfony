<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The CMS card "Regionen" (#60): the regions stated for the venue by hand and its primary
 * region. A null primary means the proposed one, which cannot be locked.
 */
final readonly class ChangeVenueRegions implements AuditableCommand
{
    /**
     * @param list<string> $changedFields
     * @param list<string> $statedRegionIds
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public array $statedRegionIds,
        public ?string $primaryRegionId,
        public bool $primaryLocked,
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
