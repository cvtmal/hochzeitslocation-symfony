<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * The prices of a venue's profile (#70, #77), in whole francs: the CMS stores whole francs as Rappen
 * (`*_rappen`, S24), and the read model divides by 100. VenueDetailQuery passes it only when the
 * package shows prices; NULL means the venue gave no value. `externalCatererFee` (#79) is a "Standard" field:
 * NULL as well when the package does not show those (Package::showsStandardFields()).
 */
final readonly class DetailPrices
{
    public function __construct(
        public ?int $roomRentFrom,
        public ?int $roomRentTo,
        public ?int $menuFrom,
        public ?int $minimumSpend,
        public ?int $externalCatererFee = null,
    ) {
    }

    public function hasAny(): bool
    {
        return null !== $this->roomRentFrom || null !== $this->roomRentTo || null !== $this->menuFrom || null !== $this->minimumSpend || null !== $this->externalCatererFee;
    }
}
