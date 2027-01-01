<?php

declare(strict_types=1);

namespace App\Admin\Repository;

use App\Admin\Entity\Notification;
use App\Admin\Exception\NotificationNotFound;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Notification>
 */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    /**
     * The user is part of the lookup, so another user's id cannot be told from an unknown one.
     *
     * @throws NotificationNotFound
     */
    public function getForUser(string $id, string $userId): Notification
    {
        return $this->findOneBy(['id' => $id, 'user' => $userId]) ?? throw NotificationNotFound::forId($id);
    }

    public function markAllRead(string $userId, \DateTimeImmutable $now): void
    {
        $this->createQueryBuilder('n')
            ->update()
            ->set('n.readAt', ':now')
            ->set('n.updatedAt', ':now')
            ->where('n.user = :user')
            ->andWhere('n.readAt IS NULL')
            ->setParameter('now', $now, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('user', $userId)
            ->getQuery()
            ->execute();
    }
}
