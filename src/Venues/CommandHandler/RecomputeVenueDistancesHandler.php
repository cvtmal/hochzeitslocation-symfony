<?php

declare(strict_types=1);

namespace App\Venues\CommandHandler;

use App\Shared\Messenger\CommandHandlerInterface;
use App\Venues\Command\PurgeListingsCache;
use App\Venues\Command\RecomputeVenueDistances;
use App\Venues\Repository\VenueRepository;
use App\Venues\ValueObject\RecomputeDistancesResult;
use App\Venues\VenueDistances;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DispatchAfterCurrentBusStamp;

/**
 * Venue by venue, in batches of BATCH: recomputes the distances (VenueDistances) and counts. Flushes and clears
 * after each batch, unless it is a dry run, which writes nothing. Not audited, no `cms_edited_at`: the pairs are
 * computed, not edited. After a real run that changed a pair it purges the listings once, after the commit: the
 * detail pages show the distances and the listings filter by them (`access=station`).
 */
final class RecomputeVenueDistancesHandler implements CommandHandlerInterface
{
    public const int BATCH = 100;

    public function __construct(
        private readonly VenueRepository $venues,
        private readonly VenueDistances $distances,
        private readonly EntityManagerInterface $em,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(RecomputeVenueDistances $command): RecomputeDistancesResult
    {
        $numbers = $this->venues->numbers();

        $changed = 0;
        $withoutCoordinates = 0;
        $manualKept = 0;
        foreach (array_chunk($numbers, self::BATCH) as $batch) {
            foreach ($this->venues->findBy(['number' => $batch]) as $venue) {
                if (null === $venue->lat() || null === $venue->lng()) {
                    ++$withoutCoordinates;

                    continue;
                }
                if ($venue->isDistanceStationManual() || $venue->isDistanceHighwayManual() || $venue->isDistanceAirportManual()) {
                    ++$manualKept;
                }
                if ($this->distances->recompute($venue, $command->dryRun)) {
                    ++$changed;
                }
            }

            if (!$command->dryRun) {
                $this->em->flush();
                $this->em->clear();
            }
        }

        if (!$command->dryRun && $changed > 0) {
            $this->commandBus->dispatch(new PurgeListingsCache(), [new DispatchAfterCurrentBusStamp()]);
        }

        return new RecomputeDistancesResult(\count($numbers), $changed, \count($numbers) - $changed, $withoutCoordinates, $manualKept);
    }
}
