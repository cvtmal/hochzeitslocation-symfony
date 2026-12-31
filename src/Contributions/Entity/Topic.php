<?php

declare(strict_types=1);

namespace App\Contributions\Entity;

use App\Contributions\Repository\TopicRepository;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\TopicState;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * What a professional is asked to write a guide about (#99, R-103), with the questions for them. The state follows
 * the invitations of the topic, only forward; staff may set any state by hand. 21 topics are seeded by a migration.
 *
 * The database also checks that the searches are not negative and that the questions are a list
 * (chk_contribution_topics_searches_per_month, chk_contribution_topics_questions).
 */
#[ORM\Entity(repositoryClass: TopicRepository::class)]
#[ORM\Table(name: 'contribution_topics')]
class Topic
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $topic;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $searchTerm;

    #[ORM\Column(type: Types::INTEGER)]
    private int $searchesPerMonth;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $wantedProfession;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $workingTitle;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '[]'])]
    private array $questions;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: TopicState::class, options: ['default' => 'open'])]
    private TopicState $state = TopicState::Open;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param list<string> $questions
     */
    private function __construct(
        string $id,
        string $topic,
        ?string $searchTerm,
        int $searchesPerMonth,
        string $wantedProfession,
        string $workingTitle,
        array $questions,
        \DateTimeImmutable $at,
    ) {
        $this->id = $id;
        $this->createdAt = $at;
        $this->edit($topic, $searchTerm, $searchesPerMonth, $wantedProfession, $workingTitle, $questions, $at);
    }

    /**
     * @param string       $id        from EntityId::generate()
     * @param list<string> $questions
     */
    public static function create(
        string $id,
        string $topic,
        ?string $searchTerm,
        int $searchesPerMonth,
        string $wantedProfession,
        string $workingTitle,
        array $questions,
        \DateTimeImmutable $at,
    ): self {
        return new self($id, $topic, $searchTerm, $searchesPerMonth, $wantedProfession, $workingTitle, $questions, $at);
    }

    /**
     * @param list<string> $questions
     */
    public function edit(
        string $topic,
        ?string $searchTerm,
        int $searchesPerMonth,
        string $wantedProfession,
        string $workingTitle,
        array $questions,
        \DateTimeImmutable $at,
    ): void {
        $this->topic = $topic;
        $this->searchTerm = $searchTerm;
        $this->searchesPerMonth = $searchesPerMonth;
        $this->wantedProfession = $wantedProfession;
        $this->workingTitle = $workingTitle;
        $this->questions = $questions;
        $this->updatedAt = $at;
    }

    /**
     * Staff set the state by hand, also backwards.
     */
    public function setState(TopicState $state, \DateTimeImmutable $at): void
    {
        $this->state = $state;
        $this->updatedAt = $at;
    }

    /**
     * An invitation of this topic has reached a state. A second invitation never moves the topic back.
     */
    public function follow(InvitationState $invitation, \DateTimeImmutable $at): void
    {
        $state = match ($invitation) {
            InvitationState::Open => TopicState::Requested,
            InvitationState::Opened => null,
            InvitationState::Started => TopicState::InProgress,
            InvitationState::Submitted => TopicState::Submitted,
        };

        if (null !== $state && $state->isAfter($this->state)) {
            $this->setState($state, $at);
        }
    }

    public function id(): string
    {
        return (string) $this->id;
    }

    public function topic(): string
    {
        return $this->topic;
    }

    public function searchTerm(): ?string
    {
        return $this->searchTerm;
    }

    public function searchesPerMonth(): int
    {
        return $this->searchesPerMonth;
    }

    public function wantedProfession(): string
    {
        return $this->wantedProfession;
    }

    public function workingTitle(): string
    {
        return $this->workingTitle;
    }

    /**
     * @return list<string>
     */
    public function questions(): array
    {
        return $this->questions;
    }

    public function state(): TopicState
    {
        return $this->state;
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
