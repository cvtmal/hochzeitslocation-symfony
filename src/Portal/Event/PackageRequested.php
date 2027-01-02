<?php

declare(strict_types=1);

namespace App\Portal\Event;

use App\Venues\ValueObject\Package;

/**
 * Someone asked for a paid package, on the price page or in the entry flow. It carries plain values and the Venues
 * `Package`, so a subscriber reads nothing else of Portal; `$package` is never `Package::Free`. `$venueId` is the
 * location the wish is for, and `$amountRappen` the first year's price before VAT (#131): both are known in the entry
 * flow and null on the price page, where the visitor only types a name.
 */
final readonly class PackageRequested
{
    public function __construct(
        public string $requestId,
        public string $name,
        public string $location,
        public string $email,
        public ?string $phone,
        public Package $package,
        public ?string $message,
        public ?string $venueId = null,
        public ?int $amountRappen = null,
    ) {
    }
}
