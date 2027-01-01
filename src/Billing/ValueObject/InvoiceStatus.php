<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The stored state of our invoice (chk_billing_invoices_state). The port's {@see InvoiceState} is what the billing
 * system answers; `Transferring` exists only here: the outcome of a transfer is unknown, and it may be repeated.
 */
enum InvoiceStatus: string implements TranslatableInterface
{
    case Draft = 'draft';
    case Transferring = 'transferring';
    case Open = 'open';
    case PartlyPaid = 'partly_paid';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /**
     * An issued invoice that somebody set back to a draft over there stays issued here.
     */
    public static function fromSystem(InvoiceState $state): self
    {
        return match ($state) {
            InvoiceState::Draft, InvoiceState::Open => self::Open,
            InvoiceState::PartlyPaid => self::PartlyPaid,
            InvoiceState::Paid => self::Paid,
            InvoiceState::Cancelled => self::Cancelled,
        };
    }

    public function isEditable(): bool
    {
        return self::Draft === $this;
    }

    public function isTransferable(): bool
    {
        return self::Draft === $this || self::Transferring === $this;
    }

    public function isIssued(): bool
    {
        return !$this->isTransferable();
    }

    public function isSendable(): bool
    {
        return $this->isIssued() && self::Cancelled !== $this;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('invoice.status.'.$this->value, [], 'billing', $locale);
    }
}
