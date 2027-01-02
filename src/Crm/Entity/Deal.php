<?php

declare(strict_types=1);

namespace App\Crm\Entity;

use App\Admin\Entity\AdminUser;
use App\Crm\Repository\DealRepository;
use App\Crm\ValueObject\LostReason;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A sale to a company (S13, CRM-7): a stage in the pipeline, a venue, a package, an amount in Rappen and a contract's
 * days. The company never changes, because activities, the venue and the stage sync hang on it: delete and
 * recreate instead. `company` is RESTRICT, so deleting a company never erases contract history; `venue` is SET NULL,
 * because Venues may not know the CRM. `renewedFrom` names the deal an older renewal replaced (unique).
 * Nothing writes it any more: a contract rolls instead (#129).
 *
 * idx_crm_deals_search_key (GIN trigram on geo_search_key(name)) is an expression index and unmapped, like
 * idx_venues_search_key.
 */
#[ORM\Entity(repositoryClass: DealRepository::class)]
#[ORM\Table(name: 'crm_deals')]
#[ORM\Index(name: 'idx_crm_deals_company_id', columns: ['company_id'])]
#[ORM\Index(name: 'idx_crm_deals_venue_id', columns: ['venue_id'])]
#[ORM\Index(name: 'idx_crm_deals_stage_code', columns: ['stage_code'])]
#[ORM\Index(name: 'idx_crm_deals_owner_id', columns: ['owner_id'])]
#[ORM\Index(name: 'idx_crm_deals_started_by_id', columns: ['started_by_id'])]
#[ORM\Index(name: 'idx_crm_deals_contract_end_on', columns: ['contract_end_on'])]
#[ORM\UniqueConstraint(name: 'uk_crm_deals_renewed_from_id', columns: ['renewed_from_id'])]
class Deal
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\Column(type: Types::STRING, length: 150)]
    private string $name;

    /** Whether the name is still the generated one, which follows the package (`DealName`). A rename ends it. */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $nameGenerated;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', nullable: false, onDelete: 'RESTRICT')]
    private Company $company;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: true, onDelete: 'SET NULL')]
    private ?Venue $venue;

    /**
     * What the deal sells (#65, D6): Standard or Premium, never `free` (chk_crm_deals_package; the handlers refuse it
     * with `PackageNotForSale`).
     */
    #[ORM\Column(type: Types::STRING, length: 20, nullable: true, enumType: Package::class)]
    private ?Package $package = null;

    #[ORM\Column(type: Types::BIGINT, nullable: true)]
    private ?int $amountRappen;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $contractStartOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $contractEndOn;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expectedCloseOn;

    #[ORM\ManyToOne(targetEntity: DealStage::class)]
    #[ORM\JoinColumn(name: 'stage_code', referencedColumnName: 'code', nullable: false, onDelete: 'RESTRICT')]
    private DealStage $stage;

    #[ORM\ManyToOne(targetEntity: AdminUser::class)]
    #[ORM\JoinColumn(name: 'owner_id', nullable: true, onDelete: 'RESTRICT')]
    private ?AdminUser $owner;

    /** Who started the deal; never changes. Null for a deal from before it was recorded. */
    #[ORM\ManyToOne(targetEntity: AdminUser::class)]
    #[ORM\JoinColumn(name: 'started_by_id', nullable: true, onDelete: 'RESTRICT')]
    private ?AdminUser $startedBy;

    #[ORM\Column(type: Types::STRING, length: 30, nullable: true, enumType: LostReason::class)]
    private ?LostReason $lostReason = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $closedAt = null;

    /** When the deal entered its present phase (S37). */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $stageEnteredAt;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'renewed_from_id', nullable: true, onDelete: 'SET NULL')]
    private ?self $renewedFrom;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $id,
        string $name,
        Company $company,
        DealStage $stage,
        ?Venue $venue = null,
        ?Package $package = null,
        ?int $amountRappen = null,
        ?\DateTimeImmutable $contractStartOn = null,
        ?\DateTimeImmutable $contractEndOn = null,
        ?\DateTimeImmutable $expectedCloseOn = null,
        ?AdminUser $owner = null,
        ?self $renewedFrom = null,
        ?AdminUser $startedBy = null,
        bool $nameGenerated = false,
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->company = $company;
        $this->stage = $stage;
        $this->venue = $venue;
        $this->package = $package;
        $this->amountRappen = $amountRappen;
        $this->contractStartOn = $contractStartOn;
        $this->contractEndOn = $contractEndOn;
        $this->expectedCloseOn = $expectedCloseOn;
        $this->owner = $owner;
        $this->renewedFrom = $renewedFrom;
        $this->startedBy = $startedBy;
        $this->nameGenerated = $nameGenerated;
        $this->createdAt = new \DateTimeImmutable();
        $this->stageEnteredAt = $this->createdAt;
        $this->updatedAt = $this->createdAt;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
        $this->nameGenerated = false;
        $this->touch();
    }

    /** Takes a new generated name, unless somebody has renamed the deal. */
    public function followName(string $generated): void
    {
        if ($this->nameGenerated) {
            $this->name = $generated;
            $this->touch();
        }
    }

    public function changeVenue(?Venue $venue): void
    {
        $this->venue = $venue;
        $this->touch();
    }

    public function changePackage(?Package $package): void
    {
        $this->package = $package;
        $this->touch();
    }

    public function changeAmount(?int $rappen): void
    {
        $this->amountRappen = $rappen;
        $this->touch();
    }

    /**
     * The contract's days, always both. `ContractTermWriter` is the caller, because a won deal's term moves more than
     * the deal.
     */
    public function changeTerm(?\DateTimeImmutable $startOn, ?\DateTimeImmutable $endOn): void
    {
        $this->contractStartOn = $startOn;
        $this->contractEndOn = $endOn;
        $this->touch();
    }

    public function changeExpectedClose(?\DateTimeImmutable $on): void
    {
        $this->expectedCloseOn = $on;
        $this->touch();
    }

    public function assignOwner(?AdminUser $owner): void
    {
        $this->owner = $owner;
        $this->touch();
    }

    /**
     * Every move stamps `stageEnteredAt`. A closed stage stamps `closedAt`, a lost one also keeps the reason; moving back to an open stage clears both,
     * and leaving lost for won drops the reason. The handler requires the reason for a lost stage.
     */
    public function moveTo(DealStage $stage, ?LostReason $reason, \DateTimeImmutable $at): void
    {
        $this->stage = $stage;
        $this->lostReason = $stage->isLost() ? $reason : null;
        $this->closedAt = $stage->isClosed() ? $at : null;
        $this->stageEnteredAt = $at;
        $this->updatedAt = $at;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function company(): Company
    {
        return $this->company;
    }

    public function venue(): ?Venue
    {
        return $this->venue;
    }

    public function package(): ?Package
    {
        return $this->package;
    }

    public function amountRappen(): ?int
    {
        return $this->amountRappen;
    }

    public function contractStartOn(): ?\DateTimeImmutable
    {
        return $this->contractStartOn;
    }

    public function contractEndOn(): ?\DateTimeImmutable
    {
        return $this->contractEndOn;
    }

    public function expectedCloseOn(): ?\DateTimeImmutable
    {
        return $this->expectedCloseOn;
    }

    public function stage(): DealStage
    {
        return $this->stage;
    }

    public function owner(): ?AdminUser
    {
        return $this->owner;
    }

    public function lostReason(): ?LostReason
    {
        return $this->lostReason;
    }

    public function closedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function stageEnteredAt(): \DateTimeImmutable
    {
        return $this->stageEnteredAt;
    }

    public function renewedFrom(): ?self
    {
        return $this->renewedFrom;
    }

    public function startedBy(): ?AdminUser
    {
        return $this->startedBy;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    private function touch(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }
}
