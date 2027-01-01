<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

final readonly class InvoiceDraft
{
    /**
     * @param string            $ownReference our unique key for this invoice; it makes createDraft() repeatable
     * @param list<InvoiceLine> $lines
     */
    public function __construct(
        public string $customerReference,
        public string $ownReference,
        public string $title,
        public array $lines,
        public \DateTimeImmutable $date,
        public \DateTimeImmutable $dueOn,
    ) {
    }
}
