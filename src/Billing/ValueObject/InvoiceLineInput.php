<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * A line of our invoice as somebody wrote it. The port's {@see InvoiceLine} has no VAT rate: the billing system knows it.
 */
final readonly class InvoiceLineInput
{
    public const int MAX_PER_INVOICE = 20;

    /**
     * @param int $unitPriceRappen without VAT
     * @param int $vatBasisPoints  810 is 8.1 %
     */
    public function __construct(
        public string $text,
        public int $quantity,
        public int $unitPriceRappen,
        public int $vatBasisPoints = InvoiceTotals::VAT_BASIS_POINTS,
    ) {
    }
}
