<?php

declare(strict_types=1);

namespace App\Venues\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * The card «Häufige Fragen» (#83): the venue's question and answer entries, the whole list, in order. An empty
 * list removes every entry.
 */
final readonly class ChangeVenueFaqEntries implements AuditableCommand
{
    /**
     * @param list<string>                                  $changedFields
     * @param list<array{question: string, answer: string}> $entries
     */
    public function __construct(
        public int $venueNumber,
        public string $loadedAt,
        public array $changedFields,
        public array $entries,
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
