<?php

declare(strict_types=1);

namespace App\Crm\Repository;

use App\Crm\Entity\DealOffer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DealOffer>
 */
class DealOfferRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DealOffer::class);
    }

    /**
     * The deal's offer that no later one has replaced, expired or not; uk_crm_deal_offers_open allows one. The caller
     * holds the deal's lock.
     */
    public function openOf(string $dealId): ?DealOffer
    {
        return $this->findOneBy(['deal' => $dealId, 'replacedAt' => null]);
    }

    public function add(DealOffer $offer): void
    {
        $this->getEntityManager()->persist($offer);
    }
}
