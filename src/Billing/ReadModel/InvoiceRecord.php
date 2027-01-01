<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceStatus;
use App\Billing\ValueObject\InvoiceTotals;

/**
 * One invoice with everything its pages show: the record, its form, the transfer and the mail.
 */
final readonly class InvoiceRecord
{
    /**
     * @param string|null            $number            null before the invoice is issued, like $reference
     * @param int|null               $openRappen        null when nothing can be owed: not issued yet, or cancelled
     * @param string|null            $customerReference the customer of the billing system that the Location is linked to
     * @param string                 $loadedAt          `SaveInvoice::$loadedAt` of a form filled from this record
     * @param list<InvoiceLineInput> $lines
     */
    public function __construct(
        public string $id,
        public string $companyId,
        public ?string $dealId,
        public InvoiceStatus $status,
        public bool $overdue,
        public ?string $number,
        public ?string $reference,
        public string $title,
        public CustomerDetails $customer,
        public ?string $customerReference,
        public \DateTimeImmutable $issuedOn,
        public \DateTimeImmutable $dueOn,
        public InvoiceTotals $totals,
        public int $paidRappen,
        public ?int $openRappen,
        public ?\DateTimeImmutable $lastPaidOn,
        public ?\DateTimeImmutable $sentAt,
        public ?string $sentTo,
        public ?\DateTimeImmutable $refreshedAt,
        public string $loadedAt,
        public array $lines,
    ) {
    }
}
