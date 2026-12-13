<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\Entity\Venue;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\RecomputeRegionsResult;
use App\Venues\VenueRegionSet;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Venue by venue: recomputes the regions and counts. Flushes and clears after each venue,
 * unless it is a dry run, which writes nothing. After a real run that changed a venue's
 * regions or added `setting.lake` (#68, D3) somewhere, it purges the listings once, after the
 * commit: the landing pages select venues by region (#66), the listings filter by `lake`.
 */
final class RecomputeVenueRegionsHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueRepository $venues,
        private readonly VenueRegionSet $regions,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(RecomputeVenueRegions $command): RecomputeRegionsResult
    {
        $numbers = $this->venues->numbers();

        $changed = 0;
        $withoutRegion = 0;
        $lockedPrimaryLost = [];
        $lakeAdded = 0;
        foreach ($numbers as $number) {
            $venue = $this->venues->findOneBy(['number' => $number]);
            \assert($venue instanceof Venue);

            $change = $this->regions->recompute($venue, $command->dryRun);
            if ($change->changed) {
                ++$changed;
            }
            if (0 === $change->regionCount) {
                ++$withoutRegion;
            }
            if ($change->lockedPrimaryLost) {
                $lockedPrimaryLost[] = $number;
            }
            if ($change->lakeAdded) {
                ++$lakeAdded;
            }

            if (!$command->dryRun) {
                $this->em->flush();
                $this->em->clear();
            }
        }

        if (!$command->dryRun && ($changed > 0 || $lakeAdded > 0)) {
            $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
        }

        return new RecomputeRegionsResult(\count($numbers), $changed, \count($numbers) - $changed, $withoutRegion, $lockedPrimaryLost, $lakeAdded);
    }
}
