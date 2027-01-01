<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

/**
 * What is owed as of today on all open and partly paid invoices, however old, in Rappen with VAT. Overdue is the part
 * that was due before today.
 */
final readonly class Outstanding
{
    public function __construct(
        public int $openRappen,
        public int $openCount,
        public int $overdueRappen,
        public int $overdueCount,
    ) {
    }
}
