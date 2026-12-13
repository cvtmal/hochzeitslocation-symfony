<?php

declare(strict_types=1);

namespace App\Venues\Entity;

use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\PriceUnit;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A Hochzeitspaket of a venue (#70, R-12), ordered by position 1…20 (chk_venue_wedding_packages_position caps the
 * count). Not translated. The price is in Rappen, per guest or flat. There is no mutator: WeddingPackageSet replaces
 * the venue's rows as a whole, so a row id lives until the next save.
 */
#[ORM\Entity]
#[ORM\Table(name: 'venue_wedding_packages')]
#[ORM\Index(name: 'idx_venue_wedding_packages_venue_id', columns: ['venue_id'])]
#[ORM\UniqueConstraint(name: 'uk_venue_wedding_packages_venue_id_position', columns: ['venue_id', 'position'])]
class VenueWeddingPackage
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $title;

    #[ORM\Column(type: Types::BIGINT)]
    private int $priceRappen;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: PriceUnit::class)]
    private PriceUnit $priceUnit;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $content;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    private ?int $minGuests;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        Venue $venue,
        int $position,
        string $title,
        int $priceRappen,
        PriceUnit $priceUnit,
        ?string $content,
        ?int $minGuests,
    ) {
        $this->id = EntityId::generate();
        $this->venue = $venue;
        $this->position = $position;
        $this->title = $title;
        $this->priceRappen = $priceRappen;
        $this->priceUnit = $priceUnit;
        $this->content = $content;
        $this->minGuests = $minGuests;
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

    public function title(): string
    {
        return $this->title;
    }

    public function priceRappen(): int
    {
        return $this->priceRappen;
    }

    public function priceUnit(): PriceUnit
    {
        return $this->priceUnit;
    }

    public function content(): ?string
    {
        return $this->content;
    }

    public function minGuests(): ?int
    {
        return $this->minGuests;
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
