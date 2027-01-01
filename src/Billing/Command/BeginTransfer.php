<?php

declare(strict_types=1);

namespace App\Billing\Command;

/**
 * Step 2 of 3 of a transfer: commits that the outcome is unknown from here on, before CompleteTransfer writes to the
 * billing system. Not audited, because CompleteTransfer is.
 */
final readonly class BeginTransfer
{
    public function __construct(
        public string $invoiceId,
    ) {
    }
}
