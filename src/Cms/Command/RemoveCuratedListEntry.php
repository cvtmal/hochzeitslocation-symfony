<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Takes one entry out of the curated list (#81). The others keep their positions; the gap
 * closes at the next reorder.
 */
final readonly class RemoveCuratedListEntry implements AuditableCommand
{
    public function __construct(
        public string $id,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('curated_list_entry', $this->id);
    }

    public function auditSummary(): array
    {
        return ['action' => 'remove'];
    }
}
