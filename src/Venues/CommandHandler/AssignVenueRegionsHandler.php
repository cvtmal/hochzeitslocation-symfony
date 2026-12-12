<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Repository\VenueRepository;
use App\Venues\VenueRegionSet;

/**
 * Recomputes one venue's regions inside the transaction of the write that moved it (#60).
 *
 * It never takes VenueEditing::lock(): em->find() with a lock refreshes the entity and would
 * drop the caller's unflushed relocation. The caller already holds the venue.
 */
final class AssignVenueRegionsHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueRepository $venues,
        private readonly VenueRegionSet $regions,
    ) {
    }

    public function __invoke(AssignVenueRegions $command): void
    {
        $venue = $this->venues->findOneBy(['number' => $command->venueNumber]) ?? throw VenueNotFound::forNumber($command->venueNumber);

        $this->regions->recompute($venue);
    }
}
