<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * What the form of a new invoice starts with. A text that is not known is empty, and no text but the
 * postcode is longer than its column.
 */
final readonly class InvoicePrefill
{
    /** `billing_invoices.customer_postcode`; the one text that the sources do not cut, because half a postcode is a wrong one. */
    private const int POSTCODE_LENGTH = 10;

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

    /**
     * Whether it makes an invoice without anybody filling in the rest. The e-mail address may be missing, as in the form.
     */
    public function isComplete(): bool
    {
        $texts = [$this->name, $this->street, $this->postcode, $this->city, $this->title, $this->lineText ?? ''];

        return array_all($texts, static fn (string $text): bool => '' !== mb_trim($text))
            && mb_strlen($this->postcode) <= self::POSTCODE_LENGTH
            && null !== $this->unitPriceRappen;
    }
}
