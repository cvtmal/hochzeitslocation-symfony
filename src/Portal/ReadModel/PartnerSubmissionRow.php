<?php

declare(strict_types=1);

namespace App\Portal\ReadModel;

use App\Portal\ValueObject\PartnerCategory;
use App\Portal\ValueObject\PartnerLinkState;
use App\Portal\ValueObject\PartnerStatus;
use App\Venues\ValueObject\VenueKind;

/**
 * One partner in the staff queue (#84). `regionName` is null for "ganze Schweiz"; `logoUrl` is the 360 px JPEG.
 */
final readonly class PartnerSubmissionRow
{
    public function __construct(
        public string $id,
        public string $name,
        public string $website,
        public string $email,
        public PartnerCategory $category,
        public ?VenueKind $venueKind,
        public ?string $regionName,
        public string $logoUrl,
        public \DateTimeImmutable $submittedAt,
        public ?PartnerLinkState $linkState,
        public ?\DateTimeImmutable $linkCheckedAt,
        public PartnerStatus $status,
    ) {
    }
}
