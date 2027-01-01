<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * The reference is opaque: only the billing system that gave it can read it.
 */
final readonly class Invoice
{
    /**
     * @param int $totalRappen with VAT
     * @param int $openRappen  with VAT
     */
    public function __construct(
        public string $reference,
        public string $number,
        public InvoiceState $state,
        public int $totalRappen,
        public int $openRappen,
        public \DateTimeImmutable $date,
        public \DateTimeImmutable $dueOn,
    ) {
    }
}
