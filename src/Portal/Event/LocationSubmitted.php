<?php

declare(strict_types=1);

namespace App\Portal\Event;

use App\Venues\ValueObject\Package;

/**
 * A manager sent a location to review, and it really started (POR-12). It carries plain values, so a subscriber reads
 * nothing else of Portal. `$venueName` is here for the CRM's timeline text. `$package` and `$amountRappen` are the firm
 * order that came with it (#131), the first year's price before VAT; both are null for Gratis.
 */
final readonly class LocationSubmitted
{
    public function __construct(
        public string $venueId,
        public string $venueName,
        public string $email,
        public string $firstName,
        public string $lastName,
        public ?string $phone,
        public ?Package $package = null,
        public ?int $amountRappen = null,
    ) {
    }
}
