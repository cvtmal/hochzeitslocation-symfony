<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Deletes one guide (#80). The command carries the slug as well, so the audit row names the
 * guide as the saves did; the id decides which guide goes.
 */
final readonly class DeleteGuide implements AuditableCommand
{
    public function __construct(
        public string $id,
        public string $slug,
    ) {
    }

    /**
     * The slug (at most 64 characters, chk/handler of SaveGuide); the id when there is none.
     */
    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('guide', '' !== $this->slug && \strlen($this->slug) <= 64 ? $this->slug : $this->id);
    }

    /**
     * The id as well: the subject names the guide by its slug, which a later guide may take.
     */
    public function auditSummary(): array
    {
        return ['guide_id' => $this->id];
    }
}
