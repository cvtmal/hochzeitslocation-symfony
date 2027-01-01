<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;

/**
 * A contract nobody cancelled moves on by its length (S41), from `app:crm:roll-contracts`, one transaction per deal. The
 * handler answers whether it moved.
 */
final readonly class RollContract implements AuditableCommand
{
    public function __construct(public string $dealId)
    {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->dealId);
    }

    public function auditSummary(): array
    {
        return ['action' => 'rolled'];
    }
}
