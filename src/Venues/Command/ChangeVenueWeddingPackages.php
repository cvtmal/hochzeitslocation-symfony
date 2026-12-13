<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The CMS card "Hochzeitspakete" (#70): the whole list, in order. An empty list removes every package.
 */
final readonly class ChangeVenueWeddingPackages implements AuditableCommand
{
    /**
     * @param list<string>                                                                                       $changedFields
     * @param list<array{title: string, priceRappen: int, priceUnit: string, content: ?string, minGuests: ?int}> $packages      priceUnit is a PriceUnit value
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public array $packages,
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
