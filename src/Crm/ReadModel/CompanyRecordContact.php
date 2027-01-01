<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use App\Crm\ValueObject\Initials;

/**
 * A contact row in the Kontakte card of a Location (CRM-2, #55) and of its deals. Both read `email` and `phone` for the
 * card's lines, the Location also for the mail's recipients and the edit dialog; `VenueCompanyQuery` builds this too and
 * needs neither.
 */
final readonly class CompanyRecordContact
{
    public function __construct(
        public string $id,
        public ?string $firstName,
        public string $lastName,
        public ?string $position,
        public ?string $email = null,
        public ?string $phone = null,
    ) {
    }

    public function fullName(): string
    {
        return null === $this->firstName ? $this->lastName : $this->firstName.' '.$this->lastName;
    }

    public function initials(): string
    {
        return Initials::person($this->fullName());
    }
}
