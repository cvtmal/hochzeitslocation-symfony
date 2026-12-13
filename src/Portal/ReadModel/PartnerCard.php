<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Venues\ValueObject\VenueKind;

/**
 * One approved partner on `/partner` (#84). `venueKind` is set for a location only; `regionName` is null for
 * "ganze Schweiz". The logo is the 360 px variant: `logoSources` maps the MIME type of each stored format besides
 * JPEG (AVIF, WebP) to its URL, `logoUrl` is the JPEG every browser reads, `logoWidth` × `logoHeight` its size.
 */
final readonly class PartnerCard
{
    /**
     * @param array<string, string> $logoSources
     */
    public function __construct(
        public string $name,
        public string $website,
        public ?VenueKind $venueKind,
        public ?string $regionName,
        public array $logoSources,
        public string $logoUrl,
        public int $logoWidth,
        public int $logoHeight,
    ) {
    }
}
