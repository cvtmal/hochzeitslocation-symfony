<?php

declare(strict_types=1);

namespace App\Contributions\Repository;

use App\Contributions\Entity\Submission;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Submission>
 */
class SubmissionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Submission::class);
    }

    /**
     * Call it after `InvitationRepository::lock()`. It reads the row again even when this request already holds the
     * submission: another request may have sent it while this one waited for the lock.
     */
    public function ofLockedInvitation(string $invitationId): ?Submission
    {
        $submission = $this->createQueryBuilder('s')
            ->where('s.invitation = :invitation')
            ->setParameter('invitation', $invitationId)
            ->getQuery()
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();
        \assert(null === $submission || $submission instanceof Submission);

        return $submission;
    }

    /**
     * Persists a new submission; the bus transaction flushes it.
     */
    public function save(Submission $submission): void
    {
        $this->getEntityManager()->persist($submission);
    }
}
