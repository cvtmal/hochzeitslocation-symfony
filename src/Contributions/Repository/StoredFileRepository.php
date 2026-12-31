<?php

declare(strict_types=1);

namespace App\Contributions\Repository;

use App\Contributions\Entity\StoredFile;
use App\Contributions\Entity\Submission;
use App\Contributions\ValueObject\FileKind;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<StoredFile>
 */
class StoredFileRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, StoredFile::class);
    }

    /**
     * @return StoredFile|null null also for another invitation's file and for an id that is no UUID
     */
    public function ofInvitation(string $invitationId, string $fileId): ?StoredFile
    {
        return Uuid::isValid($fileId) ? $this->findOneBy(['id' => $fileId, 'invitation' => $invitationId]) : null;
    }

    /**
     * @return list<StoredFile>
     */
    public function ofKind(string $invitationId, FileKind $kind): array
    {
        return $this->findBy(['invitation' => $invitationId, 'kind' => $kind]);
    }

    /**
     * The video a person chose again after an interrupted upload: same name, same size.
     *
     * @param string $originalName as `StoredFile::shortName()` returns it
     */
    public function video(string $invitationId, string $originalName, int $size): ?StoredFile
    {
        return $this->findOneBy(['invitation' => $invitationId, 'kind' => FileKind::Video, 'originalName' => $originalName, 'size' => $size], ['id' => 'ASC']);
    }

    /**
     * What an invitation holds; call it under `InvitationRepository::lock()`.
     *
     * @return array{photos: int, videos: int, bytes: int} the bytes of every kind; an unfinished video counts in full
     */
    public function usage(string $invitationId): array
    {
        $row = $this->getEntityManager()->getConnection()->fetchAssociative(<<<'SQL'
            SELECT COUNT(*) FILTER (WHERE kind = :photo) AS photos,
                COUNT(*) FILTER (WHERE kind = :video) AS videos,
                COALESCE(SUM(size), 0)::bigint AS bytes
            FROM contribution_files
            WHERE invitation_id = :invitation
            SQL, ['photo' => FileKind::Photo->value, 'video' => FileKind::Video->value, 'invitation' => $invitationId]);
        \assert(\is_array($row) && is_numeric($row['photos']) && is_numeric($row['videos']) && is_numeric($row['bytes']));

        return ['photos' => (int) $row['photos'], 'videos' => (int) $row['videos'], 'bytes' => (int) $row['bytes']];
    }

    /**
     * Uploads whose last piece came before that time, of sent questionnaires too (#107).
     *
     * @return list<StoredFile>
     */
    public function unfinishedSince(\DateTimeImmutable $before): array
    {
        /** @var list<StoredFile> $files */
        $files = $this->createQueryBuilder('f')
            ->where('f.completedAt IS NULL')
            ->andWhere('f.updatedAt < :before')
            ->setParameter('before', $before, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $files;
    }

    /**
     * Complete videos, not yet deleted, of questionnaires sent before that time (#107).
     *
     * @return list<StoredFile>
     */
    public function videosSentBefore(\DateTimeImmutable $before): array
    {
        /** @var list<StoredFile> $files */
        $files = $this->createQueryBuilder('f')
            ->join(Submission::class, 's', Join::WITH, 's.invitation = f.invitation')
            ->where('f.kind = :video')
            ->andWhere('f.completedAt IS NOT NULL')
            ->andWhere('f.deletedAt IS NULL')
            ->andWhere('s.submittedAt < :before')
            ->setParameter('video', FileKind::Video)
            ->setParameter('before', $before, Types::DATETIMETZ_IMMUTABLE)
            ->getQuery()
            ->getResult();

        return $files;
    }

    /**
     * Persists a new file; the bus transaction flushes it.
     */
    public function save(StoredFile $file): void
    {
        $this->getEntityManager()->persist($file);
    }

    /**
     * Removes the row only; the bytes go with `RemoveStoredFiles` after the commit.
     */
    public function remove(StoredFile $file): void
    {
        $this->getEntityManager()->remove($file);
    }
}
