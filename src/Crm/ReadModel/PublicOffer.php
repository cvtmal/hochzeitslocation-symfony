<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * What the personal link shows: the offer as it was sent, not the deal as it is now (D6).
 */
final readonly class PublicOffer
{
    public function __construct(
        public string $id,
        public string $venueName,
        public Package $package,
        public int $amountRappen,
        public \DateTimeImmutable $expiresAt,
        public bool $confirmed,
    ) {
    }
}
