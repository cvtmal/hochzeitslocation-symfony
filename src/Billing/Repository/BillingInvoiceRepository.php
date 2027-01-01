<?php

declare(strict_types=1);

namespace App\Billing\Repository;

use App\Billing\Entity\BillingInvoice;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\ValueObject\InvoiceStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Uid\Uuid;

/**
 * @extends ServiceEntityRepository<BillingInvoice>
 */
class BillingInvoiceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingInvoice::class);
    }

    /**
     * Under `SELECT … FOR UPDATE`, so a double click waits and then finds the next state.
     *
     * @throws InvoiceNotFound
     */
    public function lock(string $id): BillingInvoice
    {
        $invoice = Uuid::isValid($id) ? $this->find($id, LockMode::PESSIMISTIC_WRITE) : null;

        return $invoice ?? throw InvoiceNotFound::forId($id);
    }

    /**
     * Every issued invoice that is not paid in full, locked.
     *
     * @return list<BillingInvoice>
     */
    public function lockOpen(): array
    {
        /** @var list<BillingInvoice> $invoices */
        $invoices = $this->createQueryBuilder('i')
            ->where('i.state IN (:states)')
            ->setParameter('states', [InvoiceStatus::Open->value, InvoiceStatus::PartlyPaid->value])
            ->orderBy('i.id')
            ->getQuery()
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        return $invoices;
    }

    public function add(BillingInvoice $invoice): void
    {
        $this->getEntityManager()->persist($invoice);
    }

    /**
     * Deletes with SQL, so that the lines go by the cascade even if some are loaded.
     */
    public function delete(string $id): void
    {
        $this->getEntityManager()->getConnection()->executeStatement('DELETE FROM billing_invoices WHERE id = ?', [$id]);
    }
}
