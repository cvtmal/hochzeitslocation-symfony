<?php

declare(strict_types=1);

namespace App\Portal\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * Staff reject a partner from the queue (#84, R-51): an approved one leaves /partner.
 */
final readonly class RejectPartnerSubmission implements AuditableCommand
{
    public function __construct(
        public string $id,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('partner_submission', $this->id);
    }

    public function auditSummary(): array
    {
        return ['status' => 'rejected'];
    }
}
