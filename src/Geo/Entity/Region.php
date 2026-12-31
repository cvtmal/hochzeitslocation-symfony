<?php

declare(strict_types=1);

namespace App\Geo\Entity;

use App\Geo\Repository\RegionRepository;
use App\Geo\ValueObject\RegionRule;
use App\Geo\ValueObject\RegionType;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A region (#60): a hub, or an area that may hang below a hub. Its rule says which cantons,
 * municipalities and circles it holds; `stated` regions may also be given to a venue by hand.
 * The 38 regions are seeded by migrations.
 *
 * The database also checks the slug's form, that only an area has a parent, that the rule has
 * its three lists and that the aliases are a list (chk_regions_slug, chk_regions_parent,
 * chk_regions_rule, chk_regions_aliases).
 */
#[ORM\Entity(repositoryClass: RegionRepository::class)]
#[ORM\Table(name: 'regions')]
#[ORM\Index(name: 'idx_regions_parent_id', columns: ['parent_id'])]
#[ORM\UniqueConstraint(name: 'uk_regions_slug', columns: ['slug'])]
class Region
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $slug;

    #[ORM\Column(type: Types::STRING, length: 100)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: RegionType::class)]
    private RegionType $type;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'RESTRICT')]
    private ?self $parent;

    #[ORM\Column(type: Types::STRING, length: 150)]
    private string $mainKeyword;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $isLake;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    private bool $stated;

    /** @var array<mixed> RegionRule's array form */
    #[ORM\Column(type: Types::JSONB)]
    private array $rule;

    /** @var list<string> further names the home search suggests the region under (#93) */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '[]'])]
    private array $aliases = [];

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $slug,
        string $name,
        RegionType $type,
        ?self $parent,
        string $mainKeyword,
        bool $isLake,
        bool $stated,
        RegionRule $rule,
    ) {
        $this->id = EntityId::generate();
        $this->slug = $slug;
        $this->name = $name;
        $this->type = $type;
        $this->parent = $parent;
        $this->mainKeyword = $mainKeyword;
        $this->isLake = $isLake;
        $this->stated = $stated;
        $this->rule = $rule->toArray();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function revise(
        string $slug,
        string $name,
        RegionType $type,
        ?self $parent,
        string $mainKeyword,
        bool $isLake,
        bool $stated,
        RegionRule $rule,
    ): void {
        $this->slug = $slug;
        $this->name = $name;
        $this->type = $type;
        $this->parent = $parent;
        $this->mainKeyword = $mainKeyword;
        $this->isLake = $isLake;
        $this->stated = $stated;
        $this->rule = $rule->toArray();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function id(): string
    {
        \assert(null !== $this->id);

        return $this->id;
    }

    public function slug(): string
    {
        return $this->slug;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function type(): RegionType
    {
        return $this->type;
    }

    public function parent(): ?self
    {
        return $this->parent;
    }

    public function mainKeyword(): string
    {
        return $this->mainKeyword;
    }

    public function isLake(): bool
    {
        return $this->isLake;
    }

    public function stated(): bool
    {
        return $this->stated;
    }

    public function rule(): RegionRule
    {
        return RegionRule::fromArray($this->rule);
    }

    /**
     * @return list<string>
     */
    public function aliases(): array
    {
        return $this->aliases;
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
