<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * «Laufzeit ändern» (S39): the correction of a term, both dates at once, each of them nullable. The expected pair is the
 * one the staff member saw; another one under the lock is stale.
 */
final readonly class ChangeContractTerm implements AuditableCommand
{
    public function __construct(
        public string $dealId,
        public ?\DateTimeImmutable $startOn,
        public ?\DateTimeImmutable $endOn,
        public ?\DateTimeImmutable $expectedStartOn,
        public ?\DateTimeImmutable $expectedEndOn,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->dealId);
    }

    public function auditSummary(): array
    {
        return [
            'start_on' => $this->startOn?->format('Y-m-d'),
            'end_on' => $this->endOn?->format('Y-m-d'),
        ];
    }
}
