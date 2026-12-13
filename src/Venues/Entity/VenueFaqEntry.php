<?php

declare(strict_types=1);

namespace App\Venues\Entity;

use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One of a venue's «Häufige Fragen» (#83, tab row 96), ordered by position 1…20 (chk_venue_faq_entries_position caps
 * the count). Not translated, as VenuePartner. There is no mutator: FaqEntrySet replaces the venue's rows as a whole,
 * so a row id lives until the next save.
 */
#[ORM\Entity]
#[ORM\Table(name: 'venue_faq_entries')]
#[ORM\Index(name: 'idx_venue_faq_entries_venue_id', columns: ['venue_id'])]
#[ORM\UniqueConstraint(name: 'uk_venue_faq_entries_venue_id_position', columns: ['venue_id', 'position'])]
class VenueFaqEntry
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $position;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $question;

    #[ORM\Column(type: Types::STRING, length: 1000)]
    private string $answer;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(Venue $venue, int $position, string $question, string $answer)
    {
        $this->id = EntityId::generate();
        $this->venue = $venue;
        $this->position = $position;
        $this->question = $question;
        $this->answer = $answer;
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

    public function question(): string
    {
        return $this->question;
    }

    public function answer(): string
    {
        return $this->answer;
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
