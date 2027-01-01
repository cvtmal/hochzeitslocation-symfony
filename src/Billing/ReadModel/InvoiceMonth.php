<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

/**
 * The invoices of one calendar month, in Rappen with VAT. Drafts, unfinished transfers and cancelled invoices do not
 * count.
 */
final readonly class InvoiceMonth
{
    /**
     * @param \DateTimeImmutable $month         midnight of the month's first day, Zurich
     * @param int                $paidRappen    what was paid in this month, whenever the invoice was written
     * @param int                $openRappen    what is still owed today on the invoices written in this month
     * @param int                $overdueRappen the part of $openRappen that was due before today
     */
    public function __construct(
        public \DateTimeImmutable $month,
        public int $invoicedRappen,
        public int $paidRappen,
        public int $openRappen,
        public int $overdueRappen,
    ) {
    }
}
