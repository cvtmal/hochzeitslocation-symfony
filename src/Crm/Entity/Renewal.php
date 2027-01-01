<?php

declare(strict_types=1);

namespace App\Crm\Entity;

use App\Admin\Entity\AdminUser;
use App\Crm\Repository\RenewalRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * What happened before one term of a won deal ended (#127, S41): one row per deal and term end
 * (uk_crm_renewals_deal_end). It holds the notice that went out, with the price it named for the next term, and the
 * cancellation. Each of the two is there whole or not at all (chk_crm_renewals_notice, chk_crm_renewals_cancelled), so a
 * term can be cancelled without a notice. `cancel()` has no caller before #129.
 */
#[ORM\Entity(repositoryClass: RenewalRepository::class)]
#[ORM\Table(name: 'crm_renewals')]
#[ORM\Index(name: 'idx_crm_renewals_notice_sent_by_id', columns: ['notice_sent_by_id'])]
#[ORM\Index(name: 'idx_crm_renewals_cancelled_by_id', columns: ['cancelled_by_id'])]
#[ORM\UniqueConstraint(name: 'uk_crm_renewals_deal_end', columns: ['deal_id', 'contract_end_on'])]
class Renewal
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Deal::class)]
    #[ORM\JoinColumn(name: 'deal_id', nullable: false, onDelete: 'CASCADE')]
    private Deal $deal;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $contractEndOn;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $noticeSentAt = null;

    #[ORM\ManyToOne(targetEntity: AdminUser::class)]
    #[ORM\JoinColumn(name: 'notice_sent_by_id', nullable: true, onDelete: 'RESTRICT')]
    private ?AdminUser $noticeSentBy = null;

    #[ORM\Column(type: Types::STRING, length: 301, nullable: true)]
    private ?string $noticeRecipientName = null;

    #[ORM\Column(type: Types::STRING, length: 254, nullable: true)]
    private ?string $noticeRecipientEmail = null;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?int $nextAmountRappen = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $cancelledAt = null;

    #[ORM\ManyToOne(targetEntity: AdminUser::class)]
    #[ORM\JoinColumn(name: 'cancelled_by_id', nullable: true, onDelete: 'RESTRICT')]
    private ?AdminUser $cancelledBy = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $id, Deal $deal, \DateTimeImmutable $contractEndOn)
    {
        $this->id = $id;
        $this->deal = $deal;
        $this->contractEndOn = $contractEndOn;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    /**
     * Sent again, the later notice replaces the earlier one.
     */
    public function recordNotice(
        \DateTimeImmutable $at,
        AdminUser $by,
        string $recipientName,
        string $recipientEmail,
        int $nextAmountRappen,
    ): void {
        $this->noticeSentAt = $at;
        $this->noticeSentBy = $by;
        $this->noticeRecipientName = $recipientName;
        $this->noticeRecipientEmail = $recipientEmail;
        $this->nextAmountRappen = $nextAmountRappen;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function cancel(\DateTimeImmutable $at, AdminUser $by): void
    {
        $this->cancelledAt = $at;
        $this->cancelledBy = $by;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function id(): string
    {
        return $this->id;
    }

    public function deal(): Deal
    {
        return $this->deal;
    }

    public function contractEndOn(): \DateTimeImmutable
    {
        return $this->contractEndOn;
    }

    public function noticeSentAt(): ?\DateTimeImmutable
    {
        return $this->noticeSentAt;
    }

    public function noticeSentBy(): ?AdminUser
    {
        return $this->noticeSentBy;
    }

    public function noticeRecipientName(): ?string
    {
        return $this->noticeRecipientName;
    }

    public function noticeRecipientEmail(): ?string
    {
        return $this->noticeRecipientEmail;
    }

    public function nextAmountRappen(): ?int
    {
        return $this->nextAmountRappen;
    }

    public function cancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    public function cancelledBy(): ?AdminUser
    {
        return $this->cancelledBy;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
