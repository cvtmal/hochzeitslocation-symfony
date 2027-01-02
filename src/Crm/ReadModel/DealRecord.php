<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * A deal record page: the deal with its names, its Location's contact rows, and what its forms offer.
 */
final readonly class DealRecord
{
    /**
     * @param string                     $stage         the code of its stage
     * @param list<CompanyRecordContact> $contacts      the contact rows of the deal's Location (#55)
     * @param list<DealFormOption>       $companyVenues the Location's Eintrag (0..1, #56) a deal can name
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $companyId,
        public string $companyName,
        public ?CompanyRecordVenue $venue,
        public ?Package $package,
        public ?int $amountRappen,
        public ?string $expectedCloseOn,
        public string $stage,
        public ?string $ownerId,
        public ?string $ownerName,
        public ?\DateTimeImmutable $closedAt,
        public \DateTimeImmutable $createdAt,
        public ?string $startedByName,
        public array $contacts,
        public array $companyVenues,
    ) {
    }
}
