<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The CMS card "Partner" (#70): the venue's Partner-Dienstleister, the whole list, in order. An empty
 * list removes every partner.
 */
final readonly class ChangeVenuePartners implements AuditableCommand
{
    /**
     * @param list<string>                                                  $changedFields
     * @param list<array{category: string, name: string, website: ?string}> $partners      category is a PartnerCategory value
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public array $partners,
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
