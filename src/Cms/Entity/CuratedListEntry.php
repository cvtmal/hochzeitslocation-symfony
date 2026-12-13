<?php

declare(strict_types=1);

namespace App\Cms\Entity;

use App\Cms\Repository\CuratedListEntryRepository;
use App\Shared\Uid\EntityId;
use App\Venues\Entity\Venue;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One venue of the curated list (#81) at its place, with the text staff wrote for it. A venue
 * is in the list once; deleting the venue removes its entry. The database also checks that
 * the position is positive and the text is not blank and at most 2000 characters
 * (chk_curated_list_entries_position, _text).
 */
#[ORM\Entity(repositoryClass: CuratedListEntryRepository::class)]
#[ORM\Table(name: 'curated_list_entries')]
#[ORM\UniqueConstraint(name: 'uk_curated_list_entries_venue_id', columns: ['venue_id'])]
#[ORM\UniqueConstraint(name: 'uk_curated_list_entries_position', columns: ['position'])]
class CuratedListEntry
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(type: Types::TEXT)]
    private string $text;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Venue $venue, int $position, string $text)
    {
        $this->id = EntityId::generate();
        $this->venue = $venue;
        $this->position = $position;
        $this->text = $text;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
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

    public function moveTo(int $position): void
    {
        $this->position = $position;
    }

    public function text(): string
    {
        return $this->text;
    }

    public function rewrite(string $text): void
    {
        $this->text = $text;
        $this->updatedAt = new \DateTimeImmutable();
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
