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
    public function __construct(
        public string $id,
        public Package $package,
        public int $amountRappen,
        public string $recipientName,
        public string $recipientEmail,
        public string $senderName,
        public \DateTimeImmutable $sentAt,
        public \DateTimeImmutable $expiresAt,
        public OfferState $state,
    ) {
    }
}
