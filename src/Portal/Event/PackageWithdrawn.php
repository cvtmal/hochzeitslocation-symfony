<?php

declare(strict_types=1);

namespace App\Portal\Event;

/**
 * A manager went back from a paid package to the one the location has, before the order was sent (#131). It follows a
 * `PackageRequested` of the same venue.
 */
final readonly class PackageWithdrawn
{
    public function __construct(public string $venueId)
    {
    }
}
