<?php

declare(strict_types=1);

namespace App\Contributions\Repository;

use App\Contributions\Entity\Invitation;
use App\Contributions\Exception\InvitationNotFound;
use App\Contributions\ValueObject\InvitationState;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Invitation>
 */
class InvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Invitation::class);
    }

    /**
     * @throws InvitationNotFound also for an id that is no UUID
     */
    public function get(string $id): Invitation
    {
        $invitation = Uuid::isValid($id) ? $this->find($id) : null;

        return $invitation ?? throw InvitationNotFound::forId($id);
    }

    /**
     * Loads the invitation under `SELECT … FOR UPDATE` (inside the bus transaction), so that a double tap on a phone
     * runs one after the other.
     *
     * @throws InvitationNotFound also for an id that is no UUID
     */
    public function lock(string $id): Invitation
    {
        $invitation = Uuid::isValid($id) ? $this->find($id, LockMode::PESSIMISTIC_WRITE) : null;

        return $invitation ?? throw InvitationNotFound::forId($id);
    }

    public function existsForTopic(string $topicId): bool
    {
        return $this->count(['topic' => $topicId]) > 0;
    }

    /**
     * Invitations never sent whose link expired before that time, locked ones too (#107).
     *
     * @return list<Invitation>
     */
    public function unsentExpiredBefore(\DateTimeImmutable $before): array
    {
        /** @var list<Invitation> $invitations */
        $invitations = $this->createQueryBuilder('i')
            ->where('i.state <> :submitted')
            ->andWhere('i.expiresAt < :before')
            ->setParameter('submitted', InvitationState::Submitted)
            ->setParameter('before', $before, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $invitations;
    }

    /**
     * Persists a new invitation; the bus transaction flushes it.
     */
    public function save(Invitation $invitation): void
    {
        $this->getEntityManager()->persist($invitation);
    }
}
