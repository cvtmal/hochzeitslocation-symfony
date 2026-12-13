<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The card "Angebot" (#79): the days the offer runs, either end open, and its text per locale
 * (at most 160 characters, `venue_translations.offer_text`).
 */
final readonly class ChangeVenueOffer implements AuditableCommand
{
    /**
     * @param list<string>               $changedFields
     * @param string|null                $from          `Y-m-d`, the first day
     * @param string|null                $until         `Y-m-d`, the last day, not before $from
     * @param array<string, string|null> $texts         locale → offer text
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public ?string $from,
        public ?string $until,
        public array $texts,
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
