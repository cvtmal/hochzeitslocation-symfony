<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * «Kündigung erfassen» (S41): the venue ends its contract with the running term. `id` is that of the record when this
 * term has none yet. `expectedEndOn` is the end the person saw; null is an unreadable one and never matches.
 */
final readonly class RecordContractCancellation implements AuditableCommand
{
    public function __construct(
        public string $id,
        public string $dealId,
        public ?\DateTimeImmutable $expectedEndOn,
        public string $actingUserId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->dealId);
    }

    public function auditSummary(): array
    {
        return ['contract_end_on' => $this->expectedEndOn?->format('Y-m-d')];
    }
}
