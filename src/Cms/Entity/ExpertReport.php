<?php

declare(strict_types=1);

namespace App\Cms\Entity;

use App\Cms\Repository\ExpertReportRepository;
use App\Media\ValueObject\GeneratedImage;
use App\Shared\Uid\EntityId;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VideoLink;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * An Erfahrungsbericht (#22) at /profi-empfehlungen/{slug}: a professional (the author) presents
 * exactly one venue, with a video, a Markdown body, one quote and a cover image. It is public
 * from `publishedOn` on; a report without a date is a draft.
 *
 * The database also checks the slug's form and the video's host, that cover and extension come
 * together, and deletes a deleted venue's reports; an author with reports cannot be deleted.
 */
#[ORM\Entity(repositoryClass: ExpertReportRepository::class)]
#[ORM\Table(name: 'expert_reports')]
#[ORM\Index(name: 'idx_expert_reports_venue_id', columns: ['venue_id'])]
#[ORM\Index(name: 'idx_expert_reports_author_id', columns: ['author_id'])]
#[ORM\UniqueConstraint(name: 'uk_expert_reports_slug', columns: ['slug'])]
class ExpertReport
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

    /** Markdown */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $intro;

    /** Markdown with H2/H3 and `bild:` images */
    #[ORM\Column(type: Types::TEXT, options: ['default' => ''])]
    private string $body;

    /** Plain text */
    #[ORM\Column(type: Types::STRING, length: 300, nullable: true)]
    private ?string $quote;

    /** The canonical link of a YouTube or Vimeo video (VideoLink::url(), chk_expert_reports_video_url) */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $videoUrl;

    /** @var array<mixed>|null the shape of GeneratedImage::toArray() plus `basename` */
    #[ORM\Column(type: Types::JSONB, nullable: true)]
    private ?array $cover = null;

    #[ORM\Column(type: Types::STRING, length: 4, nullable: true)]
    private ?string $coverExtension = null;

    #[ORM\ManyToOne(targetEntity: Venue::class)]
    #[ORM\JoinColumn(name: 'venue_id', nullable: false, onDelete: 'CASCADE')]
    private Venue $venue;

    #[ORM\ManyToOne(targetEntity: Author::class)]
    #[ORM\JoinColumn(name: 'author_id', nullable: false, onDelete: 'RESTRICT')]
    private Author $author;

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $publishedOn;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $slug,
        string $h1,
        Venue $venue,
        Author $author,
        ?string $title = null,
        ?string $metaDescription = null,
        ?string $intro = null,
        string $body = '',
        ?string $quote = null,
        ?VideoLink $video = null,
        ?\DateTimeImmutable $publishedOn = null,
    ) {
        $this->id = EntityId::generate();
        $this->createdAt = new \DateTimeImmutable();
        $this->revise($slug, $h1, $venue, $author, $title, $metaDescription, $intro, $body, $quote, $video, $publishedOn);
    }

    public function revise(
        string $slug,
        string $h1,
        Venue $venue,
        Author $author,
        ?string $title,
        ?string $metaDescription,
        ?string $intro,
        string $body,
        ?string $quote,
        ?VideoLink $video,
        ?\DateTimeImmutable $publishedOn,
    ): void {
        $this->slug = $slug;
        $this->h1 = $h1;
        $this->venue = $venue;
        $this->author = $author;
        $this->title = $title;
        $this->metaDescription = $metaDescription;
        $this->intro = $intro;
        $this->body = $body;
        $this->quote = $quote;
        $this->videoUrl = $video?->url();
        $this->publishedOn = $publishedOn;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * A new image under a basename fresh per upload; the old files stay on disk, as an author's
     * photo.
     */
    public function replaceCover(GeneratedImage $cover, string $extension, string $basename): void
    {
        $this->cover = $cover->toArray() + ['basename' => $basename];
        $this->coverExtension = $extension;
    }

    public function removeCover(): void
    {
        $this->cover = null;
        $this->coverExtension = null;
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

    public function quote(): ?string
    {
        return $this->quote;
    }

    public function videoUrl(): ?string
    {
        return $this->videoUrl;
    }

    /**
     * @return array<mixed>|null
     */
    public function cover(): ?array
    {
        return $this->cover;
    }

    public function coverExtension(): ?string
    {
        return $this->coverExtension;
    }

    public function venue(): Venue
    {
        return $this->venue;
    }

    public function author(): Author
    {
        return $this->author;
    }

    public function publishedOn(): ?\DateTimeImmutable
    {
        return $this->publishedOn;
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
