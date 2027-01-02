<?php

declare(strict_types=1);

namespace App\Crm\Entity;

use App\Admin\Entity\AdminUser;
use App\Crm\Repository\TaskRepository;
use App\Crm\ValueObject\TaskKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A to-do of a staff member (S13, CRM-5), or of everybody: the system's tasks on a deal without a «Zuständig» have no
 * assignee, a task a person writes always has one. It has a due date, is done or not, and has at most one object,
 * a company or a deal (chk_crm_tasks_one_object; none when created from the task list). A task goes with its company or
 * deal (CASCADE). `isRenewal` marks the one task `app:crm:renewal-tasks` writes for a deal's running term (uk_crm_tasks_renewal, which survives completion, so a done task is not created again);
 * while open it follows the end of the deal's term and its leaving won. When the contract rolls, a done one loses the
 * mark (`endRenewal()`), so the next term gets its own. `kind` names the other automatic tasks of a
 * deal (S39): one invoice task ever, done or not (uk_crm_tasks_invoice), and one open task of each kind
 * (uk_crm_tasks_open_kind).
 */
#[ORM\Entity(repositoryClass: TaskRepository::class)]
#[ORM\Table(name: 'crm_tasks')]
#[ORM\Index(name: 'idx_crm_tasks_assignee_id', columns: ['assignee_id'])]
#[ORM\Index(name: 'idx_crm_tasks_created_by_id', columns: ['created_by_id'])]
#[ORM\Index(name: 'idx_crm_tasks_company_id', columns: ['company_id'])]
#[ORM\Index(name: 'idx_crm_tasks_deal_id', columns: ['deal_id'])]
#[ORM\Index(name: 'idx_crm_tasks_due_on', columns: ['due_on'])]
#[ORM\UniqueConstraint(name: 'uk_crm_tasks_renewal', columns: ['deal_id'], options: ['where' => 'is_renewal'])]
#[ORM\UniqueConstraint(name: 'uk_crm_tasks_invoice', columns: ['deal_id'], options: ['where' => "((kind)::text = 'invoice'::text)"])]
#[ORM\UniqueConstraint(name: 'uk_crm_tasks_open_kind', columns: ['deal_id', 'kind'], options: ['where' => '((done_at IS NULL) AND (kind IS NOT NULL))'])]
class Task
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $title;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $dueOn;

    #[ORM\ManyToOne(targetEntity: AdminUser::class)]
    #[ORM\JoinColumn(name: 'assignee_id', nullable: true, onDelete: 'RESTRICT')]
    private ?AdminUser $assignee;

    #[ORM\ManyToOne(targetEntity: AdminUser::class)]
    #[ORM\JoinColumn(name: 'created_by_id', nullable: true, onDelete: 'RESTRICT')]
    private ?AdminUser $createdBy;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $doneAt = null;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', nullable: true, onDelete: 'CASCADE')]
    private ?Company $company;

    #[ORM\ManyToOne(targetEntity: Deal::class)]
    #[ORM\JoinColumn(name: 'deal_id', nullable: true, onDelete: 'CASCADE')]
    private ?Deal $deal;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $isRenewal;

    #[ORM\Column(type: Types::STRING, length: 20, nullable: true, enumType: TaskKind::class)]
    private ?TaskKind $kind;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    /**
     * @throws \LogicException when more than one object is given or a renewal or a kind has no deal (the handler decides first)
     */
    public function __construct(
        string $id,
        string $title,
        \DateTimeImmutable $dueOn,
        ?AdminUser $assignee,
        ?AdminUser $createdBy,
        ?Company $company = null,
        ?Deal $deal = null,
        bool $isRenewal = false,
        ?TaskKind $kind = null,
    ) {
        if (\count(array_filter([$company, $deal])) > 1) {
            throw new \LogicException('A task is linked to one object at most.');
        }
        if ($isRenewal && null === $deal) {
            throw new \LogicException('A renewal task is linked to its deal.');
        }
        if (null !== $kind && null === $deal) {
            throw new \LogicException('A task of a kind is linked to its deal.');
        }

        $this->id = $id;
        $this->title = $title;
        $this->dueOn = $dueOn;
        $this->assignee = $assignee;
        $this->createdBy = $createdBy;
        $this->company = $company;
        $this->deal = $deal;
        $this->isRenewal = $isRenewal;
        $this->kind = $kind;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function complete(\DateTimeImmutable $at): void
    {
        $this->doneAt = $at;
        $this->updatedAt = $at;
    }

    public function rename(string $title, \DateTimeImmutable $at): void
    {
        $this->title = $title;
        $this->updatedAt = $at;
    }

    public function moveDueTo(\DateTimeImmutable $dueOn, \DateTimeImmutable $at): void
    {
        $this->dueOn = $dueOn;
        $this->updatedAt = $at;
    }

    /**
     * The term this done reminder was about is over (#129): it stays in the list of done tasks as an ordinary one.
     */
    public function endRenewal(\DateTimeImmutable $at): void
    {
        $this->isRenewal = false;
        $this->updatedAt = $at;
    }

    public function reopen(): void
    {
        $this->doneAt = null;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function id(): string
    {
        return $this->id;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function dueOn(): \DateTimeImmutable
    {
        return $this->dueOn;
    }

    /**
     * Null is «Alle»: everybody's task.
     */
    public function assignee(): ?AdminUser
    {
        return $this->assignee;
    }

    public function createdBy(): ?AdminUser
    {
        return $this->createdBy;
    }

    public function doneAt(): ?\DateTimeImmutable
    {
        return $this->doneAt;
    }

    public function isDone(): bool
    {
        return null !== $this->doneAt;
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function deal(): ?Deal
    {
        return $this->deal;
    }

    public function isRenewal(): bool
    {
        return $this->isRenewal;
    }

    public function kind(): ?TaskKind
    {
        return $this->kind;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
