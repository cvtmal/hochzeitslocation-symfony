<?php

declare(strict_types=1);

namespace App\Crm\Repository;

use App\Crm\Entity\Renewal;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Renewal>
 */
class RenewalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Renewal::class);
    }

    /**
     * The row of a deal's term that ends on this day (`uk_crm_renewals_deal_end`). The caller holds the deal's lock.
     */
    public function of(string $dealId, \DateTimeImmutable $contractEndOn): ?Renewal
    {
        return $this->findOneBy(['deal' => $dealId, 'contractEndOn' => $contractEndOn]);
    }

    public function add(Renewal $renewal): void
    {
        $this->getEntityManager()->persist($renewal);
    }
}
