<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\InvoiceTab;

final readonly class InvoiceCounts
{
    /**
     * @param array<string, int> $byStatus by the value of `InvoiceStatus`, without the ones no invoice has
     */
    public function __construct(private array $byStatus)
    {
    }

    public function of(InvoiceTab $tab): int
    {
        $count = 0;
        foreach ($tab->statuses() as $status) {
            $count += $this->byStatus[$status->value] ?? 0;
        }

        return $count;
    }
}
