<?php

declare(strict_types=1);

namespace App\Geo\Repository;

use App\Geo\Entity\Region;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Region>
 */
class RegionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Region::class);
    }

    public function findOneBySlug(string $slug): ?Region
    {
        return $this->findOneBy(['slug' => $slug]);
    }
}
