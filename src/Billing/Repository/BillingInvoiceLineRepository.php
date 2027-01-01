<?php

declare(strict_types=1);

namespace App\Billing\Repository;

use App\Billing\Entity\BillingInvoice;
use App\Billing\Entity\BillingInvoiceLine;
use App\Billing\ValueObject\InvoiceLineInput;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<BillingInvoiceLine>
 */
class BillingInvoiceLineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, BillingInvoiceLine::class);
    }

    /**
     * @return list<InvoiceLineInput>
     */
    public function ofInvoice(BillingInvoice $invoice): array
    {
        return array_map(static fn (BillingInvoiceLine $line): InvoiceLineInput => $line->input(), $this->rows($invoice));
    }

    /**
     * Writes the lines at positions 1…n. The deletes are flushed first: Doctrine inserts before it deletes, and
     * uk_billing_invoice_lines_invoice_id_position is not deferrable.
     *
     * @param list<InvoiceLineInput> $lines
     */
    public function replace(BillingInvoice $invoice, array $lines): void
    {
        $em = $this->getEntityManager();
        $stored = $this->rows($invoice);
        if ($lines == array_map(static fn (BillingInvoiceLine $line): InvoiceLineInput => $line->input(), $stored)) {
            return;
        }

        foreach ($stored as $line) {
            $em->remove($line);
        }
        $em->flush();

        foreach ($lines as $index => $line) {
            $em->persist(new BillingInvoiceLine($invoice, $index + 1, $line));
        }
    }

    /**
     * @return list<BillingInvoiceLine>
     */
    private function rows(BillingInvoice $invoice): array
    {
        return $this->findBy(['invoice' => $invoice], ['position' => 'ASC']);
    }
}
