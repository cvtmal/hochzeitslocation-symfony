<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\PriceLevel;

/**
 * The CMS card "Preise" (#70): Saalmiete von–bis, Menü ab and Mindestumsatz in Rappen, and the hand-set
 * price level, which counts only while there is no menu price (Venue::changePrices()).
 */
final readonly class ChangeVenuePrices implements AuditableCommand
{
    /**
     * @param list<string> $changedFields
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public ?int $roomRentFromRappen,
        public ?int $roomRentToRappen,
        public ?int $menuFromRappen,
        public ?int $minimumSpendRappen,
        public ?PriceLevel $priceLevel,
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
