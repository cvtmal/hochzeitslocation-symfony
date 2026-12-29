<?php

declare(strict_types=1);

namespace App\Cms\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Deletes one Erfahrungsbericht (#22). The command carries the slug as well, so the audit row
 * names the report as the saves did; the id decides which report goes.
 */
final readonly class DeleteExpertReport implements AuditableCommand
{
    public function __construct(
        public string $id,
        public string $slug,
    ) {
    }

    /**
     * The slug (at most 64 characters, SaveExpertReportHandler); the id when there is none.
     */
    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('expert_report', '' !== $this->slug && \strlen($this->slug) <= 64 ? $this->slug : $this->id);
    }

    /**
     * The id as well: the subject names the report by its slug, which a later report may take.
     */
    public function auditSummary(): array
    {
        return ['expert_report_id' => $this->id];
    }
}
