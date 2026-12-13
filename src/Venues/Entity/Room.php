<?php

declare(strict_types=1);

namespace App\Venues\Entity;

use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\Seating;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A room of a venue (DP-8 "Räume", «Ausstattung» row 20), ordered by position. Name and
 * description are in RoomTranslation.
 *
 * The capacities are the banquet pair (capacity_banquet_min/_max) and the apéro maximum
 * (capacity_apero_max), one Seating case each; read and write them through
 * seatingMin()/seatingMax()/offerSeating(). `daylight` (#83) is the room's own answer, NULL
 * meaning unknown; it replaced the venue-level answer. `content_key` is the room's key in
 * venue.yaml (#9); NULL for rooms not written by the import. #83 dropped the room's own min/max
 * capacity, seminar and concert capacities, apéro min, height and floor material.
 */
#[ORM\Entity]
#[ORM\Table(name: 'rooms')]
#[ORM\Index(name: 'idx_rooms_venue_id', columns: ['venue_id'])]
#[ORM\UniqueConstraint(name: 'uk_rooms_venue_id_position', columns: ['venue_id', 'position'])]
#[ORM\UniqueConstraint(name: 'uk_rooms_venue_id_content_key', columns: ['venue_id', 'content_key'])]
class Room
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(name: 'area_m2', type: Types::INTEGER, nullable: true)]
    private ?int $areaM2;

    #[ORM\Column(type: Types::BOOLEAN, nullable: true)]
    private ?bool $daylight;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $capacityBanquetMin = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $capacityBanquetMax = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $capacityAperoMax = null;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    private ?string $contentKey;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Venue $venue,
        int $position,
        ?int $areaM2 = null,
        ?bool $daylight = null,
        ?string $contentKey = null,
    ) {
        $this->id = EntityId::generate();
        $this->venue = $venue;
        $this->position = $position;
        $this->areaM2 = $areaM2;
        $this->daylight = $daylight;
        $this->contentKey = $contentKey;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function moveTo(int $position): void
    {
        $this->position = $position;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Replaces the room's facts: its area in m² and whether it has daylight (NULL = unknown).
     */
    public function reshape(?int $areaM2, ?bool $daylight): void
    {
        $this->areaM2 = $areaM2;
        $this->daylight = $daylight;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * Sets the capacity range for one seating type; NULL/NULL removes it. Apéro has a maximum
     * only (Seating::hasMinimum()), so a minimum for it is a programming error.
     */
    public function offerSeating(Seating $seating, ?int $min, ?int $max): void
    {
        if (!$seating->hasMinimum() && null !== $min) {
            throw new \InvalidArgumentException(\sprintf('The seating "%s" has no minimum.', $seating->value));
        }
        match ($seating) {
            Seating::Banquet => [$this->capacityBanquetMin, $this->capacityBanquetMax] = [$min, $max],
            Seating::Apero => $this->capacityAperoMax = $max,
        };
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function seatingMin(Seating $seating): ?int
    {
        return match ($seating) {
            Seating::Banquet => $this->capacityBanquetMin,
            Seating::Apero => null,
        };
    }

    public function seatingMax(Seating $seating): ?int
    {
        return match ($seating) {
            Seating::Banquet => $this->capacityBanquetMax,
            Seating::Apero => $this->capacityAperoMax,
        };
    }

    public function id(): string
    {
        \assert(null !== $this->id);

        return $this->id;
    }

    public function venue(): Venue
    {
        return $this->venue;
    }

    public function position(): int
    {
        return $this->position;
    }

    public function areaM2(): ?int
    {
        return $this->areaM2;
    }

    public function daylight(): ?bool
    {
        return $this->daylight;
    }

    public function contentKey(): ?string
    {
        return $this->contentKey;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
