<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * The tabs of the invoice list. Its values are those of `?status=`.
 */
enum InvoiceTab: string
{
    case All = 'all';
    case Drafts = 'draft';
    case Open = 'open';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    /**
     * @return list<InvoiceStatus>
     */
    public function statuses(): array
    {
        return match ($this) {
            self::All => InvoiceStatus::cases(),
            self::Drafts => [InvoiceStatus::Draft, InvoiceStatus::Transferring],
            self::Open => [InvoiceStatus::Open, InvoiceStatus::PartlyPaid],
            self::Paid => [InvoiceStatus::Paid],
            self::Cancelled => [InvoiceStatus::Cancelled],
        };
    }
}
