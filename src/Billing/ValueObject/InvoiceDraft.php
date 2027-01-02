<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

final readonly class InvoiceDraft
{
    /**
     * @param CustomerDetails   $recipient    name and address as printed on this invoice; the e-mail is not used
     * @param string            $ownReference our unique key for this invoice; it makes createDraft() repeatable
     * @param list<InvoiceLine> $lines
     */
    public function __construct(
        public string $customerReference,
        public CustomerDetails $recipient,
        public string $ownReference,
        public string $title,
        public array $lines,
        public \DateTimeImmutable $date,
        public \DateTimeImmutable $dueOn,
    ) {
    }
}
