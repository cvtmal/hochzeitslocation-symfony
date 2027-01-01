<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\OfferGap;
use App\Venues\ValueObject\Package;

/**
 * What «Angebot senden» is filled with. `venueName` is the deal's Eintrag, or the Location's name without one (D6).
 * `contacts` holds only those with an address.
 */
final readonly class DealOfferDraft
{
    /**
     * @param list<CompanyRecordContact> $contacts
     */
    public function __construct(
        public string $dealId,
        public bool $lost,
        public ?Package $package,
        public ?int $amountRappen,
        public string $locationName,
        public string $venueName,
        public array $contacts,
        public string $subject,
        public string $body,
    ) {
    }

    /**
     * @return list<OfferGap>
     */
    public function gaps(): array
    {
        return array_values(array_filter([
            null === $this->package ? OfferGap::Package : null,
            null === $this->amountRappen ? OfferGap::Price : null,
            [] === $this->contacts ? OfferGap::Contact : null,
        ]));
    }

    public function isSendable(): bool
    {
        return !$this->lost && [] === $this->gaps();
    }
}
