<?php

declare(strict_types=1);

namespace App\Cms\Repository;

use App\Cms\Entity\ExpertReport;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ExpertReport>
 */
class ExpertReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ExpertReport::class);
    }

    public function findOneBySlug(string $slug): ?ExpertReport
    {
        return $this->findOneBy(['slug' => $slug]);
    }
}
