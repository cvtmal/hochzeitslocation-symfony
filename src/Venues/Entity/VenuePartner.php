<?php

declare(strict_types=1);

namespace App\Venues\Entity;

use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\PartnerCategory;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A Partner-Dienstleister a venue recommends (#70, R-13), ordered by position 1…30 (chk_venue_partners_position caps
 * the count). Not translated; the name is a proper noun, the website optional (`http(s)://`). There is no mutator:
 * PartnerSet replaces the venue's rows as a whole, so a row id lives until the next save.
 */
#[ORM\Entity]
#[ORM\Table(name: 'venue_partners')]
#[ORM\Index(name: 'idx_venue_partners_venue_id', columns: ['venue_id'])]
#[ORM\UniqueConstraint(name: 'uk_venue_partners_venue_id_position', columns: ['venue_id', 'position'])]
class VenuePartner
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: PartnerCategory::class)]
    private PartnerCategory $category;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 500, nullable: true)]
    private ?string $website;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Venue $venue, int $position, PartnerCategory $category, string $name, ?string $website)
    {
        $this->id = EntityId::generate();
        $this->venue = $venue;
        $this->position = $position;
        $this->category = $category;
        $this->name = $name;
        $this->website = $website;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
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

    public function category(): PartnerCategory
    {
        return $this->category;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function website(): ?string
    {
        return $this->website;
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
