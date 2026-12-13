<?php

declare(strict_types=1);

namespace App\Venues\Console;

use App\Venues\Command\PurgeListingsCache;
use App\Venues\Command\RecomputeVenueRegions;
use App\Venues\ValueObject\RecomputeRegionsResult;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Brings `venue_regions` up to date with the region rules (#60): after a region's rule changed, and on a
 * deploy. A venue whose regions stay the same is not written, so a second run changes nothing. A locked
 * primary region the venue is no longer in gives way to the proposal; those venues are named, so staff can
 * look at them. A venue in a lake region gets `setting.lake` (#68); after a real run that added it
 * anywhere, the listings are purged once (every purge clears the whole store, #19).
 */
#[AsCommand(name: 'app:venues:recompute-regions', description: 'Recompute the regions of every venue from the region rules')]
final class RecomputeRegionsCommand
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
        $result = $this->commandBus->dispatch(new RecomputeVenueRegions($dryRun))->last(HandledStamp::class)?->getResult();
        \assert($result instanceof RecomputeRegionsResult);

        $io->writeln(\sprintf(
            '%sVenues: %d. Changed: %d, unchanged: %d, without a region: %d, lake added: %d.',
            $dryRun ? 'Dry run: ' : '',
            $result->venues,
            $result->changed,
            $result->unchanged,
            $result->withoutRegion,
            $result->lakeAdded,
        ));
        if ([] !== $result->lockedPrimaryLost) {
            $io->writeln('Locked primary region no longer matches, proposal applied: '.implode(', ', array_map(
                static fn (int $number): string => '#'.$number,
                $result->lockedPrimaryLost,
            )));
        }

        if (!$dryRun && $result->lakeAdded > 0) {
            $this->commandBus->dispatch(new PurgeListingsCache());
        }

        return Command::SUCCESS;
    }
}
