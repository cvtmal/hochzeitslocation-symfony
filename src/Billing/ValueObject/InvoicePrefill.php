<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * What the form of a new invoice starts with. A text that is not known is empty, and no text is longer than its column.
 */
final readonly class InvoicePrefill
{
    /**
     * @param ?string $lineText        text of the first line; null without a deal
     * @param ?int    $unitPriceRappen without VAT; null when the deal has no amount
     */
    public function __construct(
        public string $companyId,
        public ?string $dealId,
        public string $name,
        public string $street,
        public string $postcode,
        public string $city,
        public ?string $email,
        public string $title,
        public ?string $lineText,
        public ?int $unitPriceRappen,
    ) {
    }
}
