<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

final readonly class InvoiceListPage
{
    /**
     * @param list<InvoiceListRow> $rows
     */
    public function __construct(
        public array $rows,
        public int $total,
        public int $page,
        public int $perPage,
        public int $lastPage,
    ) {
    }
}
