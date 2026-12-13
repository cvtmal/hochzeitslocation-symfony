<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Rewrites the text of one curated list entry (#81). The audit row never holds the text.
 */
final readonly class SaveCuratedListEntry implements AuditableCommand
{
    /**
     * @param string      $text     plain text, trimmed by the handler
     * @param string|null $loadedAt `curated_list_entries.updated_at` in Unix seconds when the text was read; null: no stale check
     */
    public function __construct(
        public string $id,
        public string $text,
        public ?string $loadedAt = null,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('curated_list_entry', $this->id);
    }

    public function auditSummary(): array
    {
        return ['action' => 'save'];
    }
}
