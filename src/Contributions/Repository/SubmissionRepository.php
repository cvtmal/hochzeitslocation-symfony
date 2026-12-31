<?php

declare(strict_types=1);

namespace App\Contributions\Repository;

use App\Contributions\Entity\Submission;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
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

    public function ofInvitation(string $invitationId): ?Submission
    {
        return $this->findOneBy(['invitation' => $invitationId]);
    }

    /**
     * Persists a new submission; the bus transaction flushes it.
     */
    public function save(Submission $submission): void
    {
        $this->getEntityManager()->persist($submission);
    }
}
