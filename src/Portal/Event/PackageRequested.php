<?php

declare(strict_types=1);

namespace App\Portal\Event;

/**
 * Someone asked for a paid package on the price page. It carries plain values, so a subscriber reads nothing else of
 * Portal; `$package` is the code of a `RequestedPackage`.
 */
final readonly class PackageRequested
{
    public function __construct(
        public string $requestId,
        public string $name,
        public string $location,
        public string $email,
        public ?string $phone,
        public string $package,
        public ?string $message,
    ) {
    }
}
