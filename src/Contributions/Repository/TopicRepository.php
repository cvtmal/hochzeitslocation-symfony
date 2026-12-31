<?php

declare(strict_types=1);

namespace App\Contributions\Repository;

use App\Contributions\Entity\Topic;
use App\Contributions\Exception\TopicNotFound;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<Topic>
 */
class TopicRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Topic::class);
    }

    /**
     * @throws TopicNotFound also for an id that is no UUID
     */
    public function get(string $id): Topic
    {
        $topic = Uuid::isValid($id) ? $this->find($id) : null;

        return $topic ?? throw TopicNotFound::forId($id);
    }

    /**
     * Persists a new topic; the bus transaction flushes it.
     */
    public function save(Topic $topic): void
    {
        $this->getEntityManager()->persist($topic);
    }
}
