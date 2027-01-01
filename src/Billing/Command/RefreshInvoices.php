<?php

declare(strict_types=1);

namespace App\Billing\Command;

/**
 * Takes over state and amounts from the billing system. Not audited: it only reads there, and it runs every night.
 * The handler returns the numbers of the invoices that the billing system did not find, as `list<string>`.
 */
final readonly class RefreshInvoices
{
    /**
     * @param string|null $invoiceId one issued invoice in any state; null: all that are not paid in full
     */
    public function __construct(
        public ?string $invoiceId = null,
    ) {
    }
}
