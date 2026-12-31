<?php

declare(strict_types=1);

namespace App\Contributions\Entity;

use App\Contributions\Repository\StoredFileRepository;
use App\Contributions\ValueObject\FileKind;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A file an invited person uploaded (#102, R-92). The bytes are in `FileStore`, under the invitation and `storedName`.
 */
#[ORM\Entity(repositoryClass: StoredFileRepository::class)]
#[ORM\Table(name: 'contribution_files')]
#[ORM\Index(name: 'idx_contribution_files_invitation_id', columns: ['invitation_id'])]
class StoredFile
{
    private const int MAX_NAME = 255;

    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\ManyToOne(targetEntity: Invitation::class)]
    #[ORM\JoinColumn(name: 'invitation_id', nullable: false, onDelete: 'CASCADE')]
    private Invitation $invitation;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: FileKind::class)]
    private FileKind $kind;

    #[ORM\Column(type: Types::STRING, length: self::MAX_NAME)]
    private string $originalName;

    #[ORM\Column(type: Types::STRING, length: 60)]
    private string $storedName;

    #[ORM\Column(type: Types::BIGINT)]
    private int $size;

    #[ORM\Column(type: Types::STRING, length: 50)]
    private string $mimeType;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    private function __construct(string $id, Invitation $invitation, FileKind $kind, string $originalName, string $storedName, int $size, string $mimeType, \DateTimeImmutable $at)
    {
        $this->id = $id;
        $this->invitation = $invitation;
        $this->kind = $kind;
        $this->originalName = $originalName;
        $this->storedName = $storedName;
        $this->size = $size;
        $this->mimeType = $mimeType;
        $this->createdAt = $at;
        $this->updatedAt = $at;
    }

    /**
     * @param string $id           from EntityId::generate()
     * @param string $originalName too long a name loses its beginning, so that it keeps its extension
     */
    public static function create(string $id, Invitation $invitation, FileKind $kind, string $originalName, string $storedName, int $size, string $mimeType, \DateTimeImmutable $at): self
    {
        return new self($id, $invitation, $kind, mb_substr($originalName, -self::MAX_NAME), $storedName, $size, $mimeType, $at);
    }

    public function id(): string
    {
        return (string) $this->id;
    }

    public function invitation(): Invitation
    {
        return $this->invitation;
    }

    public function kind(): FileKind
    {
        return $this->kind;
    }

    public function originalName(): string
    {
        return $this->originalName;
    }

    public function storedName(): string
    {
        return $this->storedName;
    }

    public function size(): int
    {
        return $this->size;
    }

    public function mimeType(): string
    {
        return $this->mimeType;
    }

    public function deletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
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
