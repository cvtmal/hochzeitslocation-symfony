<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Puts a venue at the end of the curated list (#81) with its text, and answers the new
 * entry's id. The audit row names the venue, because the entry has no id yet; never the text.
 */
final readonly class AddCuratedListEntry implements AuditableCommand
{
    /**
     * @param string $venueId `venues.id`
     * @param string $text    plain text, trimmed by the handler
     */
    public function __construct(
        public string $venueId,
        public string $text,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('curated_list_entry', $this->venueId);
    }

    public function auditSummary(): array
    {
        return ['action' => 'add'];
    }
}
