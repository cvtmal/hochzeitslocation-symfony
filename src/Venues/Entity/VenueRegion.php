<?php

declare(strict_types=1);

namespace App\Venues\Entity;

use App\Geo\Entity\Region;
use App\Venues\ValueObject\VenueRegionSource;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A venue in a region (#60), one row per pair: why it is there (`source`), whether the
 * region is the venue's primary one (at most one per venue, a partial unique index) and
 * whether that choice is locked (chk_venue_regions_primary_locked: only a primary row).
 * The row goes with the venue; a region with venues cannot be deleted.
 *
 * It has no mutator: when a venue's regions change, its rows are deleted and the new set
 * is added.
 */
#[ORM\Entity]
#[ORM\Table(name: 'venue_regions')]
#[ORM\Index(name: 'idx_venue_regions_venue_id', columns: ['venue_id'])]
#[ORM\Index(name: 'idx_venue_regions_region_id', columns: ['region_id'])]
#[ORM\UniqueConstraint(name: 'uk_venue_regions_venue_id_primary', columns: ['venue_id'], options: ['where' => 'is_primary'])]
class VenueRegion
{
    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Id]
    #[ORM\ManyToOne(targetEntity: Region::class)]
    #[ORM\JoinColumn(name: 'region_id', nullable: false, onDelete: 'RESTRICT')]
    private Region $region;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: VenueRegionSource::class)]
    private VenueRegionSource $source;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $isPrimary;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $primaryLocked;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Venue $venue,
        Region $region,
        VenueRegionSource $source,
        bool $isPrimary = false,
        bool $primaryLocked = false,
    ) {
        $this->venue = $venue;
        $this->region = $region;
        $this->source = $source;
        $this->isPrimary = $isPrimary;
        $this->primaryLocked = $primaryLocked;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function venue(): Venue
    {
        return $this->venue;
    }

    public function region(): Region
    {
        return $this->region;
    }

    public function source(): VenueRegionSource
    {
        return $this->source;
    }

    public function isPrimary(): bool
    {
        return $this->isPrimary;
    }

    public function primaryLocked(): bool
    {
        return $this->primaryLocked;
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
