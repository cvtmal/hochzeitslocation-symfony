<?php

declare(strict_types=1);

namespace App\Portal\Event;

use App\Venues\ValueObject\Package;

/**
 * Staff accepted a location and it is online (#131). `$package` and `$amountRappen` are what the manager ordered, the
 * first year's price before VAT; both are null for Gratis. `$email` is the submitting manager's, null once that account
 * is deleted.
 */
final readonly class LocationAccepted
{
    public function __construct(
        public string $venueId,
        public ?string $email,
        public ?Package $package,
        public ?int $amountRappen,
    ) {
    }
}
