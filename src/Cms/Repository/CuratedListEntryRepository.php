<?php

declare(strict_types=1);

namespace App\Cms\Repository;

use App\Cms\Entity\CuratedListEntry;
use App\Cms\Exception\CuratedListEntryNotFound;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<CuratedListEntry>
 */
class CuratedListEntryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CuratedListEntry::class);
    }

    /**
     * @throws CuratedListEntryNotFound
     */
    public function get(string $id): CuratedListEntry
    {
        $entry = Uuid::isValid($id) ? $this->find($id) : null;

        return $entry ?? throw CuratedListEntryNotFound::forId($id);
    }

    /**
     * @return list<CuratedListEntry>
     */
    public function allInOrder(): array
    {
        return $this->findBy([], ['position' => 'ASC']);
    }

    /** The place after the last entry; 1 for an empty list. */
    public function nextPosition(): int
    {
        $max = $this->createQueryBuilder('e')
            ->select('MAX(e.position)')
            ->getQuery()
            ->getSingleScalarResult();

        return null === $max ? 1 : (int) $max + 1;
    }

    public function hasVenue(string $venueId): bool
    {
        return Uuid::isValid($venueId) && null !== $this->findOneBy(['venue' => $venueId]);
    }

    public function add(CuratedListEntry $entry): void
    {
        $this->getEntityManager()->persist($entry);
    }

    public function remove(CuratedListEntry $entry): void
    {
        $this->getEntityManager()->remove($entry);
    }
}
