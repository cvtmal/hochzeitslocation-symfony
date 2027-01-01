<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\InvoiceStatus;

final readonly class InvoiceListRow
{
    /**
     * @param string|null $number     null before the invoice is issued: show the title
     * @param int|null    $openRappen null when nothing can be owed: not issued yet, or cancelled
     */
    public function __construct(
        public string $id,
        public ?string $number,
        public string $title,
        public string $customerName,
        public \DateTimeImmutable $issuedOn,
        public \DateTimeImmutable $dueOn,
        public int $totalRappen,
        public ?int $openRappen,
        public InvoiceStatus $status,
        public bool $overdue,
    ) {
    }
}
