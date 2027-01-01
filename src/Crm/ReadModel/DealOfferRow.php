<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\OfferState;
use App\Venues\ValueObject\Package;

/**
 * One sent offer on the deal's page.
 */
final readonly class DealOfferRow
{
    /**
     * @param array<string, string> $confirmation the venue's answers, by `ConfirmationField::key()`
     */
    public function __construct(
        public Package $package,
        public int $amountRappen,
        public string $recipientName,
        public string $recipientEmail,
        public string $senderName,
        public \DateTimeImmutable $sentAt,
        public \DateTimeImmutable $expiresAt,
        public OfferState $state,
        public ?\DateTimeImmutable $confirmedAt,
        public array $confirmation,
    ) {
    }
}
