<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Gives the curated list (#81) a new order: every entry's id, first to last. The ids must be
 * exactly the list's, else the sender showed an older list.
 */
final readonly class ReorderCuratedList implements AuditableCommand
{
    /**
     * @param list<string> $entryIds
     */
    public function __construct(
        public array $entryIds,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('curated_list', 'main');
    }

    public function auditSummary(): array
    {
        return ['count' => \count($this->entryIds)];
    }
}
