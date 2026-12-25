<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * One crawled venue as a Gratis listing, ready for its `venue.yaml` (`EventlokaleVenueMapper`). It holds
 * facts only: no eventlokale text, photo, rating or contact person. `notes` say what was dropped, by rule,
 * without the value.
 */
final readonly class EventlokaleListing
{
    /**
     * @param list<string> $furtherKinds `terms.kind`: at most three, never the main kind, never `special`
     * @param list<string> $settings     `terms.setting`
     * @param list<string> $notes
     */
    public function __construct(
        public int $id,
        public string $key,
        public string $name,
        public string $mainKind,
        public array $furtherKinds,
        public ?int $capacityMin,
        public int $capacityMax,
        public ?string $street,
        public string $zip,
        public string $town,
        public string $cantonCode,
        public ?float $lat,
        public ?float $lng,
        public ?string $phone,
        public string $inquiryEmail,
        public ?string $website,
        public array $settings,
        public ?string $mainSetting,
        public string $summary,
        public array $notes,
    ) {
    }
}
