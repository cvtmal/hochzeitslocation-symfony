<?php

declare(strict_types=1);

namespace App\Contributions\Entity;

use App\Contributions\Repository\InvitationRepository;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;
use App\Venues\Entity\Venue;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The invitation of one person to contribute (#95, S30): a personal link with a secret, valid for 60 days. Only its
 * own methods change the state, and only forward. The last activity is the person's, never that of staff.
 */
#[ORM\Entity(repositoryClass: InvitationRepository::class)]
#[ORM\Table(name: 'contribution_invitations')]
#[ORM\UniqueConstraint(name: 'uk_contribution_invitations_token', columns: ['token'])]
#[ORM\Index(name: 'idx_contribution_invitations_venue_id', columns: ['venue_id'])]
#[ORM\Index(name: 'idx_contribution_invitations_topic_id', columns: ['topic_id'])]
class Invitation
{
    public const int VALID_DAYS = 60;

    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: InvitationKind::class)]
    private InvitationKind $kind;

    #[ORM\Column(type: Types::STRING, length: 43)]
    private string $token;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 180, nullable: true)]
    private ?string $email;

    #[ORM\Column(type: Types::STRING, length: 30, nullable: true, enumType: Profession::class)]
    private ?Profession $profession;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: true, onDelete: 'SET NULL')]
    private ?Venue $venue;

    /** What a guide is about; null for an expert report. */
    #[ORM\ManyToOne(targetEntity: Topic::class)]
    #[ORM\JoinColumn(name: 'topic_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Topic $topic;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $note;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: InvitationState::class, options: ['default' => 'open'])]
    private InvitationState $state = InvitationState::Open;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lockedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastActivityAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        string $id,
        InvitationKind $kind,
        string $token,
        string $name,
        ?string $email,
        ?Profession $profession,
        ?Venue $venue,
        ?Topic $topic,
        ?string $note,
        \DateTimeImmutable $at,
    ) {
        $this->id = $id;
        $this->kind = $kind;
        $this->token = $token;
        $this->name = $name;
        $this->email = $email;
        $this->profession = $profession;
        $this->venue = $venue;
        $this->topic = $topic;
        $this->note = $note;
        $this->expiresAt = self::validFrom($at);
        $this->createdAt = $at;
        $this->updatedAt = $at;
    }

    /**
     * @param string $id    from EntityId::generate()
     * @param string $token from InvitationToken::generate()
     */
    public static function create(
        string $id,
        InvitationKind $kind,
        string $token,
        string $name,
        ?string $email,
        ?Profession $profession,
        ?Venue $venue,
        ?Topic $topic,
        ?string $note,
        \DateTimeImmutable $at,
    ): self {
        return new self($id, $kind, $token, $name, $email, $profession, $venue, $topic, $note, $at);
    }

    /**
     * The person has visited the link.
     *
     * @return bool whether the state changed
     */
    public function open(\DateTimeImmutable $at): bool
    {
        return InvitationState::Open === $this->state && $this->advance(InvitationState::Opened, $at);
    }

    /**
     * The person has saved a first answer.
     *
     * @return bool whether the state changed
     */
    public function start(\DateTimeImmutable $at): bool
    {
        return \in_array($this->state, [InvitationState::Open, InvitationState::Opened], true)
            && $this->advance(InvitationState::Started, $at);
    }

    /**
     * The person has sent the answers.
     *
     * @return bool whether the state changed
     */
    public function submit(\DateTimeImmutable $at): bool
    {
        return InvitationState::Submitted !== $this->state && $this->advance(InvitationState::Submitted, $at);
    }

    /**
     * The person has saved again, which changes no state.
     */
    public function recordActivity(\DateTimeImmutable $at): void
    {
        $this->lastActivityAt = $at;
        $this->updatedAt = $at;
    }

    public function extend(\DateTimeImmutable $at): void
    {
        $this->expiresAt = self::validFrom($at);
        $this->updatedAt = $at;
    }

    public function lock(\DateTimeImmutable $at): void
    {
        $this->lockedAt = $at;
        $this->updatedAt = $at;
    }

    public function isUsable(\DateTimeImmutable $at): bool
    {
        return null === $this->lockedAt && $this->expiresAt > $at;
    }

    public function id(): string
    {
        return (string) $this->id;
    }

    public function kind(): InvitationKind
    {
        return $this->kind;
    }

    public function token(): string
    {
        return $this->token;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function email(): ?string
    {
        return $this->email;
    }

    public function profession(): ?Profession
    {
        return $this->profession;
    }

    public function venue(): ?Venue
    {
        return $this->venue;
    }

    public function topic(): ?Topic
    {
        return $this->topic;
    }

    public function note(): ?string
    {
        return $this->note;
    }

    public function state(): InvitationState
    {
        return $this->state;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function lastActivityAt(): ?\DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function advance(InvitationState $state, \DateTimeImmutable $at): bool
    {
        $this->state = $state;
        $this->lastActivityAt = $at;
        $this->updatedAt = $at;

        return true;
    }

    private static function validFrom(\DateTimeImmutable $at): \DateTimeImmutable
    {
        return $at->modify(\sprintf('+%d days', self::VALID_DAYS));
    }
}
