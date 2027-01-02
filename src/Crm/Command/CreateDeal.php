<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Package;

/**
 * A new deal of a Location (S37). It always starts at `new`; the handler generates its name and takes the Location's
 * Eintrag. Package and amount may still be open (null). The starter is kept and is its first owner; null when the venue signed up itself (#131), so the deal has neither and belongs to everybody. The id comes from EntityId::generate() before dispatch, so the caller can redirect to the record.
 */
final readonly class CreateDeal implements AuditableCommand
{
    public function __construct(
        public string $id,
        public string $companyId,
        public ?Package $package,
        public ?int $amountRappen,
        public ?string $starterId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->id);
    }

    public function auditSummary(): array
    {
        return ['fields' => ['name', 'venue', 'package', 'amount', 'owner', 'started_by']];
    }
}
