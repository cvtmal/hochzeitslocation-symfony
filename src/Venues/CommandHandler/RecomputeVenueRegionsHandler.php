<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\Entity\Venue;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\RecomputeRegionsResult;
use App\Venues\VenueRegionSet;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Venue by venue: recomputes the regions and counts. Flushes and clears after each venue,
 * unless it is a dry run, which writes nothing. It purges no cache: no page shows a venue's
 * regions yet.
 */
final class RecomputeVenueRegionsHandler implements CommandHandlerInterface
{
    public function __construct(
        private readonly VenueRepository $venues,
        private readonly VenueRegionSet $regions,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function __invoke(RecomputeVenueRegions $command): RecomputeRegionsResult
    {
        $numbers = $this->venues->numbers();

        $changed = 0;
        $withoutRegion = 0;
        $lockedPrimaryLost = [];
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

            if (!$command->dryRun) {
                $this->em->flush();
                $this->em->clear();
            }
        }

        return new RecomputeRegionsResult(\count($numbers), $changed, \count($numbers) - $changed, $withoutRegion, $lockedPrimaryLost);
    }
}
