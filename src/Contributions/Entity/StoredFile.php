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

    /** Smaller than `size` while a video is still arriving. */
    #[ORM\Column(type: Types::BIGINT)]
    private int $bytesReceived;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $completedAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    private function __construct(string $id, Invitation $invitation, FileKind $kind, string $originalName, string $storedName, int $size, string $mimeType, int $bytesReceived, \DateTimeImmutable $at)
    {
        $this->id = $id;
        $this->invitation = $invitation;
        $this->kind = $kind;
        $this->originalName = $originalName;
        $this->storedName = $storedName;
        $this->size = $size;
        $this->mimeType = $mimeType;
        $this->bytesReceived = $bytesReceived;
        $this->completedAt = $bytesReceived === $size ? $at : null;
        $this->createdAt = $at;
        $this->updatedAt = $at;
    }

    /**
     * A file that arrived in one request.
     *
     * @param string $id from EntityId::generate()
     */
    public static function create(string $id, Invitation $invitation, FileKind $kind, string $originalName, string $storedName, int $size, string $mimeType, \DateTimeImmutable $at): self
    {
        return new self($id, $invitation, $kind, self::shortName($originalName), $storedName, $size, $mimeType, $size, $at);
    }

    /**
     * A video before its first byte (#105). Its type is unknown until the first piece, see `identify()`.
     *
     * @param string $id from EntityId::generate()
     */
    public static function announceVideo(string $id, Invitation $invitation, string $originalName, int $size, \DateTimeImmutable $at): self
    {
        return new self($id, $invitation, FileKind::Video, self::shortName($originalName), $id.'.part', $size, 'application/octet-stream', 0, $at);
    }

    /**
     * The name as it is stored: too long a name loses its beginning, so that it keeps its extension.
     */
    public static function shortName(string $name): string
    {
        return mb_substr($name, -self::MAX_NAME);
    }

    public function identify(string $mimeType, string $storedName): void
    {
        $this->mimeType = $mimeType;
        $this->storedName = $storedName;
    }

    /**
     * @param int $bytesReceived all bytes so far, not those of the last piece
     */
    public function receive(int $bytesReceived, \DateTimeImmutable $at): void
    {
        $this->bytesReceived = $bytesReceived;
        $this->updatedAt = $at;
        if ($bytesReceived === $this->size) {
            $this->completedAt = $at;
        }
    }

    /**
     * The bytes are gone, the row stays for staff (#107).
     */
    public function markDeleted(\DateTimeImmutable $at): void
    {
        $this->deletedAt = $at;
        $this->updatedAt = $at;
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

    public function bytesReceived(): int
    {
        return $this->bytesReceived;
    }

    public function completedAt(): ?\DateTimeImmutable
    {
        return $this->completedAt;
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
