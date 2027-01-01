<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * What the CRM and the Eintrag know for a new invoice, as it is stored. `deal` fields are null without a deal.
 * `offer` fields are what the venue filled in when it confirmed the deal's newest confirmed offer, null where it left
 * one empty.
 */
final readonly class InvoicePrefillFacts
{
    public function __construct(
        public string $companyId,
        public string $companyName,
        public ?string $companyLegalName,
        public ?string $companyAddress,
        public ?string $companyEmail,
        public ?string $contactEmail,
        public ?string $venueLegalName,
        public ?string $venueBillingAddress,
        public ?string $venueStreet,
        public ?string $venueZip,
        public ?string $venueTown,
        public ?string $dealId,
        public ?string $dealName,
        public ?Package $dealPackage,
        public ?int $dealAmountRappen,
        public ?\DateTimeImmutable $dealContractStartOn,
        public ?\DateTimeImmutable $dealContractEndOn,
        public ?string $offerCompany,
        public ?string $offerStreet,
        public ?string $offerPostcode,
        public ?string $offerTown,
        public ?string $offerEmail,
    ) {
    }
}
