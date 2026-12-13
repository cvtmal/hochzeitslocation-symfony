<?php

declare(strict_types=1);

namespace App\Cms\Repository;

use App\Cms\Entity\Guide;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Guide>
 */
class GuideRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Guide::class);
    }

    public function findOneBySlug(string $slug): ?Guide
    {
        return $this->findOneBy(['slug' => $slug]);
    }
}
