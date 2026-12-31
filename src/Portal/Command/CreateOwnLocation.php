<?php

declare(strict_types=1);

namespace App\Portal\Command;

use App\Venues\ValueObject\VenueKind;

/**
 * A manager creates a location of their own (#45): unpublished, Basic, with active access and a draft submission. It
 * stands at the town's centre, or where the geocoder finds the street. Not auditable itself: the commands it nests
 * leave the audit rows.
 *
 * With `$draftId` (#97) the answers come from that entry draft, which is deleted in the same transaction.
 */
final readonly class CreateOwnLocation
{
    public const int MAX_UNFINISHED = 10;

    public function __construct(
        public string $portalUserId,
        public string $name,
        public int $capacityMax,
        public string $town,
        public ?string $cantonCode = null,
        public ?string $draftId = null,
        public ?string $street = null,
        public ?VenueKind $mainKind = null,
        public ?string $setting = null,
        public ?int $capacityMin = null,
        public ?int $capacityIdealMin = null,
        public ?int $capacityIdealMax = null,
        public ?string $usage = null,
    ) {
    }
}
