<?php

declare(strict_types=1);

namespace App\Portal\Command;

use App\Venues\ValueObject\Package;

/**
 * The paid package a manager asked for in the entry flow (#104); null forgets it. The database refuses `Package::Free`.
 */
final readonly class RememberPackage
{
    public function __construct(
        public int $venueNumber,
        public ?Package $package,
    ) {
    }
}
