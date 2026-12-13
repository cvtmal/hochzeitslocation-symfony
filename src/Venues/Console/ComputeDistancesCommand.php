<?php

declare(strict_types=1);

namespace App\Venues\Console;

use App\Venues\Command\RecomputeVenueDistances;
use App\Venues\ValueObject\RecomputeDistancesResult;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Brings every venue's station, motorway exit and airport distance up to date with its coordinates and
 * `transport_points` (#85): on a deploy, right after `app:geo:import-transport-points`, and by hand. A pair set
 * by hand is kept; a kind without points leaves its pairs alone. A second run changes nothing. Always exit 0.
 */
#[AsCommand(name: 'app:venues:compute-distances', description: 'Compute the station, motorway exit and airport distances of every venue')]
final class ComputeDistancesCommand
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Say what would change, write nothing')]
        bool $dryRun = false,
    ): int {
        $result = $this->commandBus->dispatch(new RecomputeVenueDistances($dryRun))->last(HandledStamp::class)?->getResult();
        \assert($result instanceof RecomputeDistancesResult);

        $io->writeln(\sprintf(
            '%sVenues: %d. Changed: %d, unchanged: %d, without coordinates: %d, with a pair set by hand: %d.',
            $dryRun ? 'Dry run: ' : '',
            $result->venues,
            $result->changed,
            $result->unchanged,
            $result->withoutCoordinates,
            $result->manualKept,
        ));

        return Command::SUCCESS;
    }
}
