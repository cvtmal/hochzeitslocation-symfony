<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * What "Paket anwenden" would change: a won deal sold `offered` and the venue has another package. `current` goes into
 * the form as `expected`, so a package that moved while the form was open is a conflict. `venueId` is for the event the
 * controller fires after the change.
 */
final readonly class PackageOffer
{
    public function __construct(
        public string $dealId,
        public string $venueId,
        public string $venueName,
        public Package $current,
        public Package $offered,
    ) {
    }
}
