<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * One completely filled venue (`CompleteVenuesQuery`) with the package it has now, so the grant can leave a bought
 * package alone without dispatching a command.
 */
final readonly class CompleteVenue
{
    public function __construct(
        public int $number,
        public Package $package,
        public bool $packageGranted,
    ) {
    }

    /**
     * A paid package the venue bought itself.
     */
    public function hasBoughtPackage(): bool
    {
        return $this->package->isPaid() && !$this->packageGranted;
    }
}
