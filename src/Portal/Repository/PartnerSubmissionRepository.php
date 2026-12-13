<?php

declare(strict_types=1);

namespace App\Portal\Repository;

use App\Portal\Entity\PartnerSubmission;
use App\Portal\Exception\PartnerSubmissionNotFound;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<PartnerSubmission>
 */
class PartnerSubmissionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PartnerSubmission::class);
    }

    /**
     * @throws PartnerSubmissionNotFound also for an id that is no UUID
     */
    public function get(string $id): PartnerSubmission
    {
        $submission = Uuid::isValid($id) ? $this->find($id) : null;

        return $submission ?? throw PartnerSubmissionNotFound::forId($id);
    }

    /**
     * Persists a new submission; the bus transaction flushes it.
     */
    public function save(PartnerSubmission $submission): void
    {
        $this->getEntityManager()->persist($submission);
    }
}
