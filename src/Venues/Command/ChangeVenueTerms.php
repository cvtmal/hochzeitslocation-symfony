<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\VenueKind;

/**
 * The CMS card "Merkmale" (#24, D16; #59): the Haupt-Art (`venues.main_kind`), the six filter
 * groups (setting, kind, style, infrastructure, technology, surroundings; #83 dropped
 * suitable_for and furniture) with the main setting, and Apéro-Location. `kind` holds the
 * weitere Arten: at most three, never the Haupt-Art. A group missing from `terms` is emptied;
 * the wedding groups are ChangeVenueWeddingFacts'.
 */
final readonly class ChangeVenueTerms implements AuditableCommand
{
    /**
     * @param list<string>                $changedFields
     * @param array<string, list<string>> $terms         TermGroup value → selected codes
     * @param array<string, string|null>  $main          TermGroup value → main code (setting)
     * @param VenueKind|null              $mainKind      null only for a venue that is not published
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public array $terms,
        public array $main,
        public ?VenueKind $mainKind,
        public bool $aperoLocation,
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
