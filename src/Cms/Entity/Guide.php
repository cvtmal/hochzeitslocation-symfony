<?php

declare(strict_types=1);

namespace App\Cms\Entity;

use App\Cms\Repository\GuideRepository;
use App\Shared\Uid\EntityId;
use App\Venues\ValueObject\VideoLink;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A guide (#80) at /ratgeber/{slug}: texts, a Markdown body, an optional venue list (a stored
 * search of `/locations`), an FAQ and its author. A guide is public from `publishedOn` on; a
 * guide without a date is a draft.
 *
 * The database also checks the slug's form and that it is not `autor`, that `criteria` is an
 * object and `faq` a list (chk_guides_slug, _criteria, _faq); an author with guides cannot be
 * deleted (fk_guides_author_id, RESTRICT).
 */
#[ORM\Entity(repositoryClass: GuideRepository::class)]
#[ORM\Table(name: 'guides')]
#[ORM\Index(name: 'idx_guides_author_id', columns: ['author_id'])]
#[ORM\UniqueConstraint(name: 'uk_guides_slug', columns: ['slug'])]
class Guide
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $slug;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $title;

    #[ORM\Column(type: Types::STRING, length: 320, nullable: true)]
    private ?string $metaDescription;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $h1;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $intro;

    /** Markdown with H2/H3 */
    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    private string $body;

    /**
     * A query of `/locations`: parameter → value or list of values. No criteria are held as
     * a stdClass, so they are stored as `{}` (chk_guides_criteria), not as the `[]` an empty
     * PHP array encodes to.
     *
     * @var array<string, string|list<string>>|\stdClass
     */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '{}'])]
    private array|\stdClass $criteria;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $listHeading;

    /** @var list<array{question: string, answer: string}> the answer is Markdown */
    #[ORM\Column(type: Types::JSONB, options: ['default' => '[]'])]
    private array $faq;

    #[ORM\ManyToOne(targetEntity: Author::class)]
    #[ORM\JoinColumn(name: 'author_id', nullable: false, onDelete: 'RESTRICT')]
    private Author $author;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedOn;

    /** The canonical link of a YouTube or Vimeo video (VideoLink::url(), chk_guides_video_url) */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $videoUrl;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param array<string, string|list<string>>            $criteria
     * @param list<array{question: string, answer: string}> $faq
     */
    public function __construct(
        string $slug,
        string $h1,
        Author $author,
        ?string $title = null,
        ?string $metaDescription = null,
        ?string $intro = null,
        string $body = '',
        array $criteria = [],
        ?string $listHeading = null,
        array $faq = [],
        ?\DateTimeImmutable $publishedOn = null,
        ?VideoLink $video = null,
    ) {
        $this->id = EntityId::generate();
        $this->slug = $slug;
        $this->h1 = $h1;
        $this->author = $author;
        $this->title = $title;
        $this->metaDescription = $metaDescription;
        $this->intro = $intro;
        $this->body = $body;
        $this->criteria = [] === $criteria ? new \stdClass() : $criteria;
        $this->listHeading = $listHeading;
        $this->faq = $faq;
        $this->publishedOn = $publishedOn;
        $this->videoUrl = $video?->url();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @param array<string, string|list<string>>            $criteria
     * @param list<array{question: string, answer: string}> $faq
     */
    public function revise(
        string $slug,
        string $h1,
        Author $author,
        ?string $title,
        ?string $metaDescription,
        ?string $intro,
        string $body,
        array $criteria,
        ?string $listHeading,
        array $faq,
        ?\DateTimeImmutable $publishedOn,
        ?VideoLink $video,
    ): void {
        $this->slug = $slug;
        $this->h1 = $h1;
        $this->author = $author;
        $this->title = $title;
        $this->metaDescription = $metaDescription;
        $this->intro = $intro;
        $this->body = $body;
        $this->criteria = [] === $criteria ? new \stdClass() : $criteria;
        $this->listHeading = $listHeading;
        $this->faq = $faq;
        $this->publishedOn = $publishedOn;
        $this->videoUrl = $video?->url();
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

    public function title(): ?string
    {
        return $this->title;
    }

    public function metaDescription(): ?string
    {
        return $this->metaDescription;
    }

    public function h1(): string
    {
        return $this->h1;
    }

    public function intro(): ?string
    {
        return $this->intro;
    }

    public function body(): string
    {
        return $this->body;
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

    public function listHeading(): ?string
    {
        return $this->listHeading;
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    public function faq(): array
    {
        return $this->faq;
    }

    public function author(): Author
    {
        return $this->author;
    }

    public function publishedOn(): ?\DateTimeImmutable
    {
        return $this->publishedOn;
    }

    public function videoUrl(): ?string
    {
        return $this->videoUrl;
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
