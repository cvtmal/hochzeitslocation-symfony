<?php

declare(strict_types=1);

namespace App\Seo\ValueObject;

use App\Geo\ValueObject\Canton;
use App\Venues\ReadModel\VenueDetail;
use App\Venues\ReadModel\VenueSnippetFacts;
use App\Venues\ValueObject\VenueKind;

/**
 * What the built meta description says about a venue (#89, R-62). `setting` is the code of the main Lage.
 */
final readonly class VenueDescriptionFacts
{
    public function __construct(
        public string $name,
        public ?string $town,
        public ?Canton $canton,
        public ?VenueKind $kind,
        public ?string $setting,
        public ?int $guests,
        public string $summary,
        public VenueSnippetFacts $snippet,
    ) {
    }

    public static function fromDetail(VenueDetail $venue, VenueSnippetFacts $snippet): self
    {
        return new self(
            $venue->name,
            $venue->place->townName,
            $venue->place->canton,
            $venue->mainKind,
            $venue->mainSetting?->code,
            $venue->capacityMax,
            $venue->summary,
            $snippet,
        );
    }
}
