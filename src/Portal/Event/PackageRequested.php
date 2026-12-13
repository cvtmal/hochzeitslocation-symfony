<?php

declare(strict_types=1);

namespace App\Portal\Event;

use App\Venues\ValueObject\Package;

/**
 * Someone asked for a paid package on the price page. It carries plain values and the Venues `Package`, so a
 * subscriber reads nothing else of Portal; `$package` is never `Package::Free` (the form refuses it).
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
    ) {
    }
}
