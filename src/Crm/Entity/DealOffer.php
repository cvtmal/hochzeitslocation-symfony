<?php

declare(strict_types=1);

namespace App\Crm\Entity;

use App\Admin\Entity\AdminUser;
use App\Crm\Repository\DealOfferRepository;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An offer that went out by e-mail with a personal link (#119, S38). Package, price and recipient are a snapshot of the
 * sending: the link shows them, whatever becomes of the deal. A deal has at most one offer that is not replaced
 * (uk_crm_deal_offers_open).
 */
#[ORM\Entity(repositoryClass: DealOfferRepository::class)]
#[ORM\Table(name: 'crm_deal_offers')]
#[ORM\Index(name: 'idx_crm_deal_offers_deal_id', columns: ['deal_id'])]
#[ORM\Index(name: 'idx_crm_deal_offers_sent_by_id', columns: ['sent_by_id'])]
#[ORM\UniqueConstraint(name: 'uk_crm_deal_offers_token', columns: ['token'])]
#[ORM\UniqueConstraint(name: 'uk_crm_deal_offers_open', columns: ['deal_id'], options: ['where' => '(replaced_at IS NULL)'])]
class DealOffer
{
    /** How long the link works (Q-4). */
    public const int VALID_DAYS = 180;

    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: Deal::class)]
    #[ORM\JoinColumn(name: 'deal_id', nullable: false, onDelete: 'CASCADE')]
    private Deal $deal;

    #[ORM\Column(type: Types::STRING, length: 43)]
    private string $token;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: Package::class)]
    private Package $package;

    #[ORM\Column(type: Types::BIGINT)]
    private int $amountRappen;

    #[ORM\Column(type: Types::STRING, length: 301)]
    private string $recipientName;

    #[ORM\Column(type: Types::STRING, length: 254)]
    private string $recipientEmail;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $sentAt;

    #[ORM\ManyToOne(targetEntity: AdminUser::class)]
    #[ORM\JoinColumn(name: 'sent_by_id', nullable: false, onDelete: 'RESTRICT')]
    private AdminUser $sentBy;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $replacedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $confirmedAt = null;

    /**
     * The answers by `OfferConfirmationField` value. Empty is held as a stdClass, so it is stored as `{}`
     * (chk_crm_deal_offers_confirmation), not as `[]`.
     *
     * @var array<string, string>|\stdClass
     */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '{}'])]
    private array|\stdClass $confirmation;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $id,
        Deal $deal,
        string $token,
        Package $package,
        int $amountRappen,
        string $recipientName,
        string $recipientEmail,
        \DateTimeImmutable $sentAt,
        AdminUser $sentBy,
    ) {
        $this->id = $id;
        $this->deal = $deal;
        $this->token = $token;
        $this->package = $package;
        $this->amountRappen = $amountRappen;
        $this->recipientName = $recipientName;
        $this->recipientEmail = $recipientEmail;
        $this->sentAt = $sentAt;
        $this->sentBy = $sentBy;
        $this->expiresAt = $sentAt->modify(\sprintf('+%d days', self::VALID_DAYS));
        $this->confirmation = new \stdClass();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = $this->createdAt;
    }

    public function replace(\DateTimeImmutable $at): void
    {
        $this->replacedAt = $at;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @param array<string, string> $answers by `OfferConfirmationField` value
     */
    public function confirm(array $answers, \DateTimeImmutable $at): void
    {
        $this->confirmation = [] === $answers ? new \stdClass() : $answers;
        $this->confirmedAt = $at;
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

    public function token(): string
    {
        return $this->token;
    }

    public function package(): Package
    {
        return $this->package;
    }

    public function amountRappen(): int
    {
        return $this->amountRappen;
    }

    public function recipientName(): string
    {
        return $this->recipientName;
    }

    public function recipientEmail(): string
    {
        return $this->recipientEmail;
    }

    public function sentAt(): \DateTimeImmutable
    {
        return $this->sentAt;
    }

    public function sentBy(): AdminUser
    {
        return $this->sentBy;
    }

    public function expiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function replacedAt(): ?\DateTimeImmutable
    {
        return $this->replacedAt;
    }

    public function confirmedAt(): ?\DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    /**
     * @return array<string, string>
     */
    public function confirmation(): array
    {
        /* @var array<string, string> */
        return (array) $this->confirmation;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }
}
