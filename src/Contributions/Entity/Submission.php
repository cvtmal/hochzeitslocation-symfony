<?php

declare(strict_types=1);

namespace App\Contributions\Entity;

use App\Cms\Entity\ExpertReport;
use App\Cms\Entity\Guide;
use App\Contributions\Exception\SubmissionClosed;
use App\Contributions\Repository\SubmissionRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The answers of an invited person (#98, R-91): one per invitation, created at the first save and closed when sent.
 * An answer is never deleted, also not when a changed profession hides its question (R-101).
 */
#[ORM\Entity(repositoryClass: SubmissionRepository::class)]
#[ORM\Table(name: 'contribution_submissions')]
#[ORM\UniqueConstraint(name: 'uk_contribution_submissions_invitation_id', columns: ['invitation_id'])]
#[ORM\Index(name: 'idx_contribution_submissions_expert_report_id', columns: ['expert_report_id'])]
#[ORM\Index(name: 'idx_contribution_submissions_guide_id', columns: ['guide_id'])]
class Submission
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Invitation::class)]
    #[ORM\JoinColumn(name: 'invitation_id', nullable: false, onDelete: 'CASCADE')]
    private Invitation $invitation;

    /** @var array<string, mixed>|\stdClass an object when empty: `[]` would be stored as a list, which the CHECK refuses */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '{}'])]
    private array|\stdClass $answers;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 1])]
    private int $currentStep = 1;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    /** The draft made from the answers (#106); null again when staff delete it. */
    #[ORM\ManyToOne(targetEntity: ExpertReport::class)]
    #[ORM\JoinColumn(name: 'expert_report_id', nullable: true, onDelete: 'SET NULL')]
    private ?ExpertReport $expertReport = null;

    /** The same for a Hochzeitstipp (#108). */
    #[ORM\ManyToOne(targetEntity: Guide::class)]
    #[ORM\JoinColumn(name: 'guide_id', nullable: true, onDelete: 'SET NULL')]
    private ?Guide $guide = null;

    /** @var array<string, string>|\stdClass file id to the basename of its article image; an object when empty, as the answers */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '{}'])]
    private array|\stdClass $articleImages;

    /** When staff were told that the videos will be deleted. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $videoReminderSentAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    private function __construct(string $id, Invitation $invitation, \DateTimeImmutable $at)
    {
        $this->id = $id;
        $this->invitation = $invitation;
        $this->answers = new \stdClass();
        $this->articleImages = new \stdClass();
        $this->createdAt = $at;
        $this->updatedAt = $at;
    }

    /**
     * @param string $id from EntityId::generate()
     */
    public static function create(string $id, Invitation $invitation, \DateTimeImmutable $at): self
    {
        return new self($id, $invitation, $at);
    }

    /**
     * Replaces the answers it names and keeps all others.
     *
     * @param array<string, mixed> $answers     by field code
     * @param int                  $currentStep the step to resume at, from 1
     *
     * @throws SubmissionClosed
     */
    public function save(array $answers, int $currentStep, \DateTimeImmutable $at): void
    {
        if (null !== $this->submittedAt) {
            throw SubmissionClosed::forInvitation($this->invitation->id());
        }

        $merged = [...$this->answers(), ...$answers];
        $this->answers = [] === $merged ? new \stdClass() : $merged;
        $this->currentStep = $currentStep;
        $this->updatedAt = $at;
    }

    /**
     * @return bool false when it was already sent
     */
    public function submit(\DateTimeImmutable $at): bool
    {
        if (null !== $this->submittedAt) {
            return false;
        }

        $this->submittedAt = $at;
        $this->updatedAt = $at;

        return true;
    }

    public function takeOver(ExpertReport $report): void
    {
        $this->expertReport = $report;
    }

    public function takeOverGuide(Guide $guide): void
    {
        $this->guide = $guide;
    }

    /**
     * Keeps the ones it has, also after the guide was deleted: the images stay under "Bilder für Beiträge".
     *
     * @param array<string, string> $basenames by file id
     */
    public function addArticleImages(array $basenames): void
    {
        if ([] === $basenames) {
            return;
        }

        $this->articleImages = [...$this->articleImages(), ...$basenames];
    }

    public function markVideoReminderSent(\DateTimeImmutable $at): void
    {
        $this->videoReminderSentAt = $at;
        $this->updatedAt = $at;
    }

    public function id(): string
    {
        return (string) $this->id;
    }

    public function invitation(): Invitation
    {
        return $this->invitation;
    }

    /**
     * @return array<string, mixed>
     */
    public function answers(): array
    {
        /** @var array<string, mixed> $answers */
        $answers = (array) $this->answers;

        return $answers;
    }

    public function currentStep(): int
    {
        return $this->currentStep;
    }

    public function submittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function expertReport(): ?ExpertReport
    {
        return $this->expertReport;
    }

    public function guide(): ?Guide
    {
        return $this->guide;
    }

    public function videoReminderSentAt(): ?\DateTimeImmutable
    {
        return $this->videoReminderSentAt;
    }

    /**
     * @return array<string, string> the basename of the article image by file id
     */
    public function articleImages(): array
    {
        /** @var array<string, string> $basenames */
        $basenames = (array) $this->articleImages;

        return $basenames;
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
