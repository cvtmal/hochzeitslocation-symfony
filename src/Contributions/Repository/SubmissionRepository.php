<?php

declare(strict_types=1);

namespace App\Contributions\Repository;

use App\Contributions\Entity\StoredFile;
use App\Contributions\Entity\Submission;
use App\Contributions\ValueObject\FileKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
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
     * Sent questionnaires in that time that still have a complete video and whose reminder did not go out yet.
     *
     * @return list<Submission>
     */
    public function dueForVideoReminder(\DateTimeImmutable $from, \DateTimeImmutable $before): array
    {
        /** @var list<Submission> $submissions */
        $submissions = $this->createQueryBuilder('s')
            ->where('s.videoReminderSentAt IS NULL')
            ->andWhere('s.submittedAt >= :from')
            ->andWhere('s.submittedAt < :before')
            ->andWhere(\sprintf('EXISTS (SELECT f.id FROM %s f WHERE f.invitation = s.invitation AND f.kind = :video AND f.completedAt IS NOT NULL AND f.deletedAt IS NULL)', StoredFile::class))
            ->setParameter('from', $from, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('before', $before, Types::DATETIMETZ_IMMUTABLE)
            ->setParameter('video', FileKind::Video)
            ->getQuery()
            ->getResult();

        return $submissions;
    }

    /**
     * Persists a new submission; the bus transaction flushes it.
     */
    public function save(Submission $submission): void
    {
        $this->getEntityManager()->persist($submission);
    }
}
