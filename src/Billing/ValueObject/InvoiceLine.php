<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

final readonly class InvoiceLine
{
    /**
     * @param int $unitPriceRappen without VAT
     */
    public function __construct(
        public string $text,
        public int $quantity,
        public int $unitPriceRappen,
    ) {
    }
}
