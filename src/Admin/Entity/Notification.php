<?php

declare(strict_types=1);

namespace App\Admin\Entity;

use App\Admin\Repository\NotificationRepository;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One line in a back-office user's bell (S40), written by NotifyUser and read by UnreadNotificationsQuery.
 */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Table(name: 'admin_notifications')]
#[ORM\Index(name: 'idx_admin_notifications_user_id', columns: ['user_id'])]
class Notification
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private string $id;

    #[ORM\ManyToOne(targetEntity: AdminUser::class)]
    #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
    private AdminUser $user;

    #[ORM\Column(type: Types::STRING, length: 200)]
    private string $text;

    #[ORM\Column(type: Types::STRING, length: 255)]
    private string $path;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(AdminUser $user, string $text, string $path, \DateTimeImmutable $now)
    {
        $this->id = EntityId::generate();
        $this->user = $user;
        $this->text = $text;
        $this->path = $path;
        $this->createdAt = $now;
        $this->updatedAt = $now;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function user(): AdminUser
    {
        return $this->user;
    }

    public function text(): string
    {
        return $this->text;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function markRead(\DateTimeImmutable $now): void
    {
        if (null !== $this->readAt) {
            return;
        }

        $this->readAt = $now;
        $this->updatedAt = $now;
    }
}
