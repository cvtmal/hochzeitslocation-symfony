<?php

declare(strict_types=1);

namespace App\Cms\Entity;

use App\Cms\Repository\LandingPageRepository;
use App\Geo\Entity\Region;
use App\Shared\Uid\EntityId;
use App\Shared\ValueObject\LandingPageType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A landing page (#66) at its short URL: a region's page, a kind or modifier page (a stored
 * search of `/locations`) or a combination of both. `parent` builds the breadcrumb. The
 * texts are optional; a page without them shows fallbacks built from its name. The 52 pages
 * of «Seitenstruktur» are seeded by the migration.
 *
 * The database also checks the slug's form (one inner slash at most), that the type fits
 * region and criteria, that a page is not its own parent, that `sections` is a list of at
 * most three and `faq` a list (chk_landing_pages_slug, _shape, _parent, _sections, _faq).
 */
#[ORM\Entity(repositoryClass: LandingPageRepository::class)]
#[ORM\Table(name: 'landing_pages')]
#[ORM\Index(name: 'idx_landing_pages_region_id', columns: ['region_id'])]
#[ORM\Index(name: 'idx_landing_pages_parent_id', columns: ['parent_id'])]
#[ORM\UniqueConstraint(name: 'uk_landing_pages_slug', columns: ['slug'])]
class LandingPage
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $slug;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 10, enumType: LandingPageType::class)]
    private LandingPageType $type;

    #[ORM\ManyToOne(targetEntity: Region::class)]
    #[ORM\JoinColumn(name: 'region_id', nullable: true, onDelete: 'RESTRICT')]
    private ?Region $region;

    /**
     * A query of `/locations`: parameter → value or list of values. No criteria are held as
     * a stdClass, so they are stored as `{}` (chk_landing_pages_shape), not as the `[]` an
     * empty PHP array encodes to.
     *
     * @var array<string, string|list<string>>|\stdClass
     */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '{}'])]
    private array|\stdClass $criteria;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'RESTRICT')]
    private ?self $parent;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $mainKeyword;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $indexable;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $title;

    #[ORM\Column(type: Types::STRING, length: 320, nullable: true)]
    private ?string $metaDescription;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $h1;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $intro;

    /** @var list<array{heading: string, body: string}> at most three; the body is Markdown */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '[]'])]
    private array $sections;

    /** @var list<array{question: string, answer: string}> the answer is Markdown */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '[]'])]
    private array $faq;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param array<string, string|list<string>>            $criteria
     * @param list<array{heading: string, body: string}>    $sections
     * @param list<array{question: string, answer: string}> $faq
     */
    public function __construct(
        string $slug,
        string $name,
        LandingPageType $type,
        ?Region $region,
        array $criteria,
        ?self $parent,
        ?string $mainKeyword,
        bool $indexable = true,
        ?string $title = null,
        ?string $metaDescription = null,
        ?string $h1 = null,
        ?string $intro = null,
        array $sections = [],
        array $faq = [],
    ) {
        $this->id = EntityId::generate();
        $this->slug = $slug;
        $this->name = $name;
        $this->type = $type;
        $this->region = $region;
        $this->criteria = [] === $criteria ? new \stdClass() : $criteria;
        $this->parent = $parent;
        $this->mainKeyword = $mainKeyword;
        $this->indexable = $indexable;
        $this->title = $title;
        $this->metaDescription = $metaDescription;
        $this->h1 = $h1;
        $this->intro = $intro;
        $this->sections = $sections;
        $this->faq = $faq;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @param array<string, string|list<string>>            $criteria
     * @param list<array{heading: string, body: string}>    $sections
     * @param list<array{question: string, answer: string}> $faq
     */
    public function revise(
        string $slug,
        string $name,
        LandingPageType $type,
        ?Region $region,
        array $criteria,
        ?self $parent,
        ?string $mainKeyword,
        bool $indexable,
        ?string $title,
        ?string $metaDescription,
        ?string $h1,
        ?string $intro,
        array $sections,
        array $faq,
    ): void {
        $this->slug = $slug;
        $this->name = $name;
        $this->type = $type;
        $this->region = $region;
        $this->criteria = [] === $criteria ? new \stdClass() : $criteria;
        $this->parent = $parent;
        $this->mainKeyword = $mainKeyword;
        $this->indexable = $indexable;
        $this->title = $title;
        $this->metaDescription = $metaDescription;
        $this->h1 = $h1;
        $this->intro = $intro;
        $this->sections = $sections;
        $this->faq = $faq;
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

    public function type(): LandingPageType
    {
        return $this->type;
    }

    public function region(): ?Region
    {
        return $this->region;
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function criteria(): array
    {
        /** @var array<string, string|list<string>> $criteria */
        $criteria = (array) $this->criteria;

        return $criteria;
    }

    public function parent(): ?self
    {
        return $this->parent;
    }

    public function mainKeyword(): ?string
    {
        return $this->mainKeyword;
    }

    public function indexable(): bool
    {
        return $this->indexable;
    }

    public function title(): ?string
    {
        return $this->title;
    }

    public function metaDescription(): ?string
    {
        return $this->metaDescription;
    }

    public function h1(): ?string
    {
        return $this->h1;
    }

    public function intro(): ?string
    {
        return $this->intro;
    }

    /**
     * @return list<array{heading: string, body: string}>
     */
    public function sections(): array
    {
        return $this->sections;
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    public function faq(): array
    {
        return $this->faq;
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
