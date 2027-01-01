<?php

declare(strict_types=1);

namespace App\Billing\Repository;

use App\Billing\Entity\BillingCustomer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BillingCustomer>
 */
class BillingCustomerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingCustomer::class);
    }

    public function add(BillingCustomer $customer): void
    {
        $this->getEntityManager()->persist($customer);
    }
}
