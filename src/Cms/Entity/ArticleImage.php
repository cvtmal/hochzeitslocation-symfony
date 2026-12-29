<?php

declare(strict_types=1);

namespace App\Cms\Entity;

use App\Cms\Repository\ArticleImageRepository;
use App\Media\ValueObject\GeneratedImage;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One image for the text of articles (#24.6): the S9 variants of one upload and the original's
 * extension, both files named after `basename`. A guide's Markdown names it as
 * `![Beschreibung](bild:<basename>)`. Nothing links the row to a guide, and it never changes.
 *
 * The database also checks the extension's vocabulary (chk_article_images_extension).
 */
#[ORM\Entity(repositoryClass: ArticleImageRepository::class)]
#[ORM\Table(name: 'article_images')]
#[ORM\UniqueConstraint(name: 'uk_article_images_basename', columns: ['basename'])]
class ArticleImage
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 36)]
    private string $basename;

    #[ORM\Column(type: Types::STRING, length: 4)]
    private string $extension;

    /** @var array<mixed> the shape of GeneratedImage::toArray() */
    #[ORM\Column(type: Types::JSONB)]
    private array $image;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    /**
     * @param string $basename  the name the original and the variants were written under
     * @param string $extension the original's extension: jpg, png or webp
     */
    public function __construct(string $basename, string $extension, GeneratedImage $image)
    {
        $this->id = EntityId::generate();
        $this->basename = $basename;
        $this->extension = $extension;
        $this->image = $image->toArray();
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function id(): string
    {
        \assert(null !== $this->id);

        return $this->id;
    }

    public function basename(): string
    {
        return $this->basename;
    }

    public function extension(): string
    {
        return $this->extension;
    }

    public function image(): GeneratedImage
    {
        return GeneratedImage::fromArray($this->image);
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
