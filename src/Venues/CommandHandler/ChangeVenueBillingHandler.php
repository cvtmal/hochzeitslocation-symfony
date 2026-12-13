<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\ChangeVenueBilling;
use App\Venues\VenueEditing;

/**
 * Firmenname and Rechnungsadresse of #79. No page shows them, so no listing is purged; the venue
 * purge of `close()` stays, as for every CMS write.
 */
final class ChangeVenueBillingHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueEditing $editing,
    ) {
    }

    public function __invoke(ChangeVenueBilling $command): void
    {
        $venue = $this->editing->open($command->venueNumber, $command->loadedAt);

        $venue->changeBilling($command->legalName, $command->billingAddress);

        $this->editing->close($venue, purgeListings: false);
    }
}
