<?php

declare(strict_types=1);

namespace App\Cms\Repository;

use App\Cms\Entity\LandingPage;
use App\Cms\Entity\LandingPageSlugHistory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<LandingPageSlugHistory>
 */
class LandingPageSlugHistoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, LandingPageSlugHistory::class);
    }

    public function findOneBySlug(string $slug): ?LandingPageSlugHistory
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /**
     * Removes the page's own history row of the slug at once (a DQL delete, not at flush), so
     * the page can take the slug back and a new row may follow in the same flush.
     */
    public function deleteForPage(LandingPage $page, string $slug): void
    {
        $this->getEntityManager()
            ->createQuery(\sprintf('DELETE FROM %s h WHERE h.landingPage = :page AND h.slug = :slug', LandingPageSlugHistory::class))
            ->setParameters(['page' => $page, 'slug' => $slug])
            ->execute();
    }
}
