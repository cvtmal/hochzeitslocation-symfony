<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

/**
 * What «Hinweis senden» is filled with. `venueName` is the deal's Eintrag, or the Location's name without one (D6).
 * `contacts` holds only those with an address. `amountRappen` is the price to offer for the next term.
 */
final readonly class RenewalNoticeDraft
{
    /**
     * @param list<CompanyRecordContact> $contacts
     */
    public function __construct(
        public string $dealId,
        public string $locationName,
        public string $venueName,
        public ?\DateTimeImmutable $contractStartOn,
        public \DateTimeImmutable $contractEndOn,
        public ?int $amountRappen,
        public array $contacts,
        public string $subject,
        public string $body,
    ) {
    }
}
