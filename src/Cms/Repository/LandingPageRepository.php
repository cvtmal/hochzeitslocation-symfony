<?php

declare(strict_types=1);

namespace App\Cms\Repository;

use App\Cms\Entity\LandingPage;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LandingPage>
 */
class LandingPageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LandingPage::class);
    }

    public function findOneBySlug(string $slug): ?LandingPage
    {
        return $this->findOneBy(['slug' => $slug]);
    }
}
