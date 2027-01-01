<?php

declare(strict_types=1);

namespace App\Billing\Repository;

use App\Billing\Entity\BillingSettings;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BillingSettings>
 */
class BillingSettingsRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingSettings::class);
    }

    /**
     * The one row, created on the first save.
     */
    public function current(): BillingSettings
    {
        $settings = $this->find(BillingSettings::SYSTEM);
        if (null === $settings) {
            $settings = new BillingSettings();
            $this->getEntityManager()->persist($settings);
        }

        return $settings;
    }
}
