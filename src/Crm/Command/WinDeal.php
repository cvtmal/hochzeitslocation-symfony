<?php

declare(strict_types=1);

namespace App\Crm\Command;

use App\Shared\Messenger\AuditableCommand;
use App\Shared\Messenger\AuditSubject;
use App\Venues\ValueObject\Package;

/**
 * Wins a deal with the package and the price it was sold for (S39), the only way to `won`. `expected` is the phase the
 * card or the page showed: an already won deal is a no-op whatever it says, any other difference is stale (D17-b).
 * The acting user is the move's author on the timeline and nothing else; null when the venue confirmed its offer.
 */
final readonly class WinDeal implements AuditableCommand
{
    public function __construct(
        public string $dealId,
        public Package $package,
        public int $amountRappen,
        public string $expected,
        public ?string $actingUserId,
    ) {
    }

    public function auditSubject(): AuditSubject
    {
        return new AuditSubject('deal', $this->dealId);
    }

    public function auditSummary(): array
    {
        return ['from' => $this->expected, 'to' => 'won', 'package' => $this->package->value, 'amount' => $this->amountRappen];
    }
}
