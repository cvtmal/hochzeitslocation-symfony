<?php

declare(strict_types=1);

namespace App\Portal\Entity;

use App\Geo\Entity\Region;
use App\Media\ValueObject\GeneratedImage;
use App\Portal\Repository\PartnerSubmissionRepository;
use App\Portal\ValueObject\PartnerCategory;
use App\Portal\ValueObject\PartnerLinkState;
use App\Portal\ValueObject\PartnerStatus;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One form sent on /backlink (#84, R-51): the partner, its logo's S9 variants, the review and the nightly link
 * check. A location names its kind, a service does not (chk_partner_submissions_venue_kind_pair).
 */
#[ORM\Entity(repositoryClass: PartnerSubmissionRepository::class)]
#[ORM\Table(name: 'partner_submissions')]
#[ORM\Index(name: 'idx_partner_submissions_region_id', columns: ['region_id'])]
#[ORM\Index(name: 'idx_partner_submissions_status_submitted_at', columns: ['status', 'submitted_at'])]
class PartnerSubmission
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $website;

    #[ORM\Column(type: Types::STRING, length: 180)]
    private string $email;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: PartnerCategory::class)]
    private PartnerCategory $category;

    #[ORM\Column(type: Types::STRING, length: 40, nullable: true, enumType: VenueKind::class)]
    private ?VenueKind $venueKind;

    #[ORM\ManyToOne(targetEntity: Region::class)]
    #[ORM\JoinColumn(name: 'region_id', nullable: true, onDelete: 'SET NULL')]
    private ?Region $region;

    /** @var array<mixed> the shape of GeneratedImage::toArray() */
    #[ORM\Column(type: Types::JSONB)]
    private array $logo;

    #[ORM\Column(type: Types::STRING, length: 4)]
    private string $logoExtension;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: PartnerStatus::class, options: ['default' => 'submitted'])]
    private PartnerStatus $status = PartnerStatus::Submitted;

    #[ORM\Column(type: Types::STRING, length: 10, nullable: true, enumType: PartnerLinkState::class)]
    private ?PartnerLinkState $linkState = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $linkCheckedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $submittedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $decidedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    private function __construct(
        string $id,
        string $name,
        string $website,
        string $email,
        PartnerCategory $category,
        ?VenueKind $venueKind,
        ?Region $region,
        GeneratedImage $logo,
        string $logoExtension,
        \DateTimeImmutable $at,
    ) {
        $this->id = $id;
        $this->name = $name;
        $this->website = $website;
        $this->email = $email;
        $this->category = $category;
        $this->venueKind = $venueKind;
        $this->region = $region;
        $this->logo = $logo->toArray();
        $this->logoExtension = $logoExtension;
        $this->submittedAt = $at;
        $this->createdAt = $at;
        $this->updatedAt = $at;
    }

    /**
     * @param string $id            from EntityId::generate(), also the basename of the logo's files
     * @param string $logoExtension the original's extension: jpg, png or webp
     */
    public static function submit(
        string $id,
        string $name,
        string $website,
        string $email,
        PartnerCategory $category,
        ?VenueKind $venueKind,
        ?Region $region,
        GeneratedImage $logo,
        string $logoExtension,
        \DateTimeImmutable $at,
    ): self {
        return new self($id, $name, $website, $email, $category, $venueKind, $region, $logo, $logoExtension, $at);
    }

    public function id(): string
    {
        return (string) $this->id;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function website(): string
    {
        return $this->website;
    }

    public function email(): string
    {
        return $this->email;
    }

    public function category(): PartnerCategory
    {
        return $this->category;
    }

    public function venueKind(): ?VenueKind
    {
        return $this->venueKind;
    }

    public function region(): ?Region
    {
        return $this->region;
    }

    public function logo(): GeneratedImage
    {
        return GeneratedImage::fromArray($this->logo);
    }

    public function logoExtension(): string
    {
        return $this->logoExtension;
    }

    public function status(): PartnerStatus
    {
        return $this->status;
    }

    public function linkState(): ?PartnerLinkState
    {
        return $this->linkState;
    }

    public function linkCheckedAt(): ?\DateTimeImmutable
    {
        return $this->linkCheckedAt;
    }

    public function submittedAt(): \DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function decidedAt(): ?\DateTimeImmutable
    {
        return $this->decidedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * From any status; approving an approved partner again changes nothing and answers false.
     */
    public function approve(\DateTimeImmutable $at): bool
    {
        return $this->decide(PartnerStatus::Approved, $at);
    }

    /**
     * From any status; rejecting a rejected partner again changes nothing and answers false.
     */
    public function reject(\DateTimeImmutable $at): bool
    {
        return $this->decide(PartnerStatus::Rejected, $at);
    }

    public function recordLinkCheck(PartnerLinkState $state, \DateTimeImmutable $at): void
    {
        $this->linkState = $state;
        $this->linkCheckedAt = $at;
        $this->updatedAt = $at;
    }

    private function decide(PartnerStatus $status, \DateTimeImmutable $at): bool
    {
        if ($status === $this->status) {
            return false;
        }

        $this->status = $status;
        $this->decidedAt = $at;
        $this->updatedAt = $at;

        return true;
    }
}
