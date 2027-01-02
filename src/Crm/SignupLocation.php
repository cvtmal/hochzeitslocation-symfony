<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Command\CreateCompanyForVenue;
use App\Crm\Command\LinkVenue;
use App\Crm\ReadModel\PackageRequestLocationQuery;
use App\Crm\ReadModel\VenueCompanyQuery;
use App\Shared\Uid\EntityId;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * The Location of an Eintrag somebody entered: the one that has it, else the one without an Eintrag that knows the
 * person's confirmed address, which gets it, else a new one. The lookups come first because a company command leaves an
 * audit row even when it changes nothing (P1).
 */
final readonly class SignupLocation
{
    public function __construct(
        private VenueCompanyQuery $companies,
        private PackageRequestLocationQuery $locations,
        private MessageBusInterface $commandBus,
    ) {
    }

    public function companyIdOf(string $venueId, ?string $email): string
    {
        $companyId = $this->companies->companyIdOf($venueId);
        if (null !== $companyId) {
            return $companyId;
        }

        $companyId = null === $email ? null : $this->locations->unlinkedCompanyIdByEmail($email);
        if (null !== $companyId) {
            $this->commandBus->dispatch(new LinkVenue($companyId, $venueId));

            return $companyId;
        }

        $companyId = EntityId::generate();
        $this->commandBus->dispatch(new CreateCompanyForVenue($venueId, $companyId));

        // Somebody else may have made one in between; then the command changed nothing.
        return $this->companies->companyIdOf($venueId) ?? $companyId;
    }
}
