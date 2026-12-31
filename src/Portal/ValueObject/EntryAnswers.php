<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use App\Geo\ValueObject\Canton;
use App\Venues\ValueObject\VenueKind;

/**
 * What a draft has answered so far (S29): the keys of `portal_entry_drafts.answers`, each null until its screen is
 * filled in.
 */
final readonly class EntryAnswers
{
    public function __construct(
        public ?VenueKind $kind = null,
        public ?string $setting = null,
        public ?string $name = null,
        public ?string $street = null,
        public ?string $town = null,
        public ?Canton $canton = null,
        public ?int $capacityMin = null,
        public ?int $capacityIdealMin = null,
        public ?int $capacityIdealMax = null,
        public ?int $capacityMax = null,
        public ?string $usage = null,
    ) {
    }

    /**
     * @param array<string, mixed> $answers
     */
    public static function fromArray(array $answers): self
    {
        $text = static fn (string $key): ?string => \is_string($answers[$key] ?? null) ? $answers[$key] : null;
        $number = static fn (string $key): ?int => \is_int($answers[$key] ?? null) ? $answers[$key] : null;

        return new self(
            VenueKind::tryFrom($text('kind') ?? ''),
            $text('setting'),
            $text('name'),
            $text('street'),
            $text('town'),
            Canton::tryFrom($text('canton') ?? ''),
            $number('capacity_min'),
            $number('capacity_ideal_min'),
            $number('capacity_ideal_max'),
            $number('capacity_max'),
            $text('usage'),
        );
    }
}
