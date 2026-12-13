<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\Exception\VenueNotFound;
use App\Venues\Repository\VenueRepository;
use App\Venues\VenueRegionSet;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Recomputes one venue's regions inside the transaction of the write that moved it (#60).
 * When the set changed or the lake rule added `setting.lake` (#68), the listings are purged
 * after the commit, unless the caller purges them itself: the landing pages select venues by
 * region (#66).
 *
 * It never takes VenueEditing::lock(): em->find() with a lock refreshes the entity and would
 * drop the caller's unflushed relocation. The caller already holds the venue.
 */
final class AssignVenueRegionsHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueRepository $venues,
        private readonly VenueRegionSet $regions,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(AssignVenueRegions $command): void
    {
        $venue = $this->venues->findOneBy(['number' => $command->venueNumber]) ?? throw VenueNotFound::forNumber($command->venueNumber);

        $change = $this->regions->recompute($venue);
        if ($command->purgeListings && ($change->changed || $change->lakeAdded)) {
            $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
        }
    }
}
