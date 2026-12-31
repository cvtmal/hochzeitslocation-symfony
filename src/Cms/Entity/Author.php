<?php

declare(strict_types=1);

namespace App\Cms\Entity;

use App\Cms\Repository\AuthorRepository;
use App\Media\ValueObject\GeneratedImage;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * The author of guides (#80), shown in the author box of every guide and on
 * /ratgeber/autor/{slug}. The photo is optional: the S9 variants of one upload plus the
 * original's extension, named after a basename fresh per upload (held in the photo's JSON).
 *
 * The database also checks the slug's form, the extension's vocabulary and that photo and
 * extension are set together (chk_authors_slug, _photo_extension, _photo).
 */
#[ORM\Entity(repositoryClass: AuthorRepository::class)]
#[ORM\Table(name: 'authors')]
#[ORM\UniqueConstraint(name: 'uk_authors_slug', columns: ['slug'])]
class Author
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 64)]
    private string $slug;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 120, nullable: true)]
    private ?string $role;

    /** Markdown */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $bio;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $linkUrl;

    /** The full address of the profile, as InstagramProfile::url() writes it */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $instagram;

    /** @var array<mixed>|null the shape of GeneratedImage::toArray() plus `basename` */
    #[ORM\Column(type: Types::JSONB, nullable: true)]
    private ?array $photo = null;

    #[ORM\Column(type: Types::STRING, length: 4, nullable: true)]
    private ?string $photoExtension = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(
        string $slug,
        string $name,
        ?string $role = null,
        ?string $bio = null,
        ?string $linkUrl = null,
        ?string $instagram = null,
    ) {
        $this->id = EntityId::generate();
        $this->slug = $slug;
        $this->name = $name;
        $this->role = $role;
        $this->bio = $bio;
        $this->linkUrl = $linkUrl;
        $this->instagram = $instagram;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function revise(string $slug, string $name, ?string $role, ?string $bio, ?string $linkUrl, ?string $instagram): void
    {
        $this->slug = $slug;
        $this->name = $name;
        $this->role = $role;
        $this->bio = $bio;
        $this->linkUrl = $linkUrl;
        $this->instagram = $instagram;
        $this->updatedAt = new \DateTimeImmutable();
    }

    /**
     * @param string $extension the original's extension: jpg, png or webp
     * @param string $basename  the name the original and the variants were written under, fresh per upload so a
     *                          replaced photo never shares a URL with the old one; kept in the JSON as `basename`
     */
    public function replacePhoto(GeneratedImage $photo, string $extension, string $basename): void
    {
        $this->photo = $photo->toArray() + ['basename' => $basename];
        $this->photoExtension = $extension;
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function removePhoto(): void
    {
        $this->photo = null;
        $this->photoExtension = null;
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

    public function role(): ?string
    {
        return $this->role;
    }

    public function bio(): ?string
    {
        return $this->bio;
    }

    public function linkUrl(): ?string
    {
        return $this->linkUrl;
    }

    public function instagram(): ?string
    {
        return $this->instagram;
    }

    public function photo(): ?GeneratedImage
    {
        return null === $this->photo ? null : GeneratedImage::fromArray($this->photo);
    }

    /**
     * The basename of the photo's files: `/media/authors/<basename>-<width>.<format>`.
     */
    public function photoBasename(): ?string
    {
        $basename = $this->photo['basename'] ?? null;

        return \is_string($basename) ? $basename : null;
    }

    public function photoExtension(): ?string
    {
        return $this->photoExtension;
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
