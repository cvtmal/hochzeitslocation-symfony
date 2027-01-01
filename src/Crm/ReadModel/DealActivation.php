<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Venues\ValueObject\Package;

/**
 * What a deal sold, what its Eintrag has today and the deal's term, for the panel «Aktivierung» and for the list of the
 * deals that wait. `venueName`, `current` and `granted` are of the venue only while it is still the Location's Eintrag.
 * `startOn` and `endOn` are the stored dates (`2027-01-01`).
 */
final readonly class DealActivation
{
    public function __construct(
        public string $dealId,
        public string $dealName,
        public string $companyName,
        public bool $won,
        public bool $waiting,
        public ?Package $sold,
        public ?string $venueName,
        public ?Package $current,
        public bool $granted,
        public ?string $startOn,
        public ?string $endOn,
        public ?\DateTimeImmutable $closedAt,
    ) {
    }

    public function hasTerm(): bool
    {
        return null !== $this->startOn || null !== $this->endOn;
    }
}
