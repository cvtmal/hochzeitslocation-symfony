<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What a venue may fill in when it confirms an offer (S38, G23), all optional. The one list: the form, the validation,
 * the stored JSON (keyed by the value), the timeline entry and the panel walk it through `Crm\OfferConfirmationFields`,
 * so a new field is one case and one label. No length is above the invoice's own column, so an answer can be copied into an invoice as it is.
 */
enum OfferConfirmationField: string implements ConfirmationField
{
    case InvoiceCompany = 'invoice_company';
    case InvoiceStreet = 'invoice_street';
    case InvoicePostcode = 'invoice_postcode';
    case InvoiceTown = 'invoice_town';
    case InvoiceEmail = 'invoice_email';
    case Remark = 'remark';

    public function key(): string
    {
        return $this->value;
    }

    /**
     * @return 'text'|'email'|'textarea'
     */
    public function inputType(): string
    {
        return match ($this) {
            self::InvoiceEmail => 'email',
            self::Remark => 'textarea',
            default => 'text',
        };
    }

    /**
     * @return positive-int
     */
    public function maxLength(): int
    {
        return match ($this) {
            self::InvoiceCompany => 200,
            self::InvoiceStreet => 150,
            self::InvoicePostcode => 10,
            self::InvoiceTown => 100,
            self::InvoiceEmail => 254,
            self::Remark => 2000,
        };
    }

    public function labelKey(): string
    {
        return 'offer.field.'.$this->value;
    }
}
