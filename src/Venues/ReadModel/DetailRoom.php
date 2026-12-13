<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Media\ValueObject\Picture;

/**
 * One card of the Räume carousel (DP-8) with the content of its "Rauminfos" (capacities per
 * seating, description) and "Eckdaten" (area, daylight) dialogs. A room has no capacity of its
 * own since #83 (P-1): the card shows its first seating, the banquet range where there is one.
 */
final readonly class DetailRoom
{
    /**
     * @param list<DetailSeating> $seatings in the order banquet, apero
     * @param ?bool               $daylight «Tageslicht» (#83); null means unknown
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $description,
        public ?int $areaM2,
        public ?bool $daylight,
        public array $seatings,
        public ?Picture $photo,
    ) {
    }

    public function withPhoto(Picture $photo): self
    {
        return new self($this->id, $this->name, $this->description, $this->areaM2, $this->daylight, $this->seatings, $photo);
    }

    /**
     * The capacity of the room card: the first seating (banquet before apéro), or null.
     */
    public function guests(): ?DetailSeating
    {
        return $this->seatings[0] ?? null;
    }

    /**
     * Whether the "Rauminfos" dialog has content.
     */
    public function hasInfo(): bool
    {
        return [] !== $this->seatings || null !== $this->description;
    }

    /**
     * Whether the "Eckdaten" dialog has content.
     */
    public function hasFacts(): bool
    {
        return null !== $this->areaM2 || null !== $this->daylight;
    }
}
