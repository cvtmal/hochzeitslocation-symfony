<?php

declare(strict_types=1);

namespace App\Contributions\Console;

use App\Contributions\Command\PurgeContributions;
use App\Contributions\Command\RemindOfVideos;
use App\Contributions\ValueObject\PurgedContributions;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Run daily by cron (#107), R-97. Safe to repeat. The reminders come after the purge and in a transaction of their own, so
 * a mail never undoes a deletion and none announces what is already gone.
 */
#[AsCommand(name: 'app:contributions:purge', description: 'Delete unsent invitations, videos and unfinished uploads past their retention period, and remind of the next videos')]
final class PurgeContributionsCommand
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Only report how much would be deleted and sent')]
        bool $dryRun = false,
    ): int {
        $purged = $this->commandBus->dispatch(new PurgeContributions($dryRun))->last(HandledStamp::class)?->getResult();
        \assert($purged instanceof PurgedContributions);

        $io->writeln(\sprintf(
            $dryRun ? '%d invitations, %d videos and %d unfinished uploads would be deleted.' : '%d invitations, %d videos and %d unfinished uploads deleted.',
            $purged->invitations,
            $purged->videos,
            $purged->uploads,
        ));

        $reminders = $this->commandBus->dispatch(new RemindOfVideos($dryRun))->last(HandledStamp::class)?->getResult();
        \assert(\is_int($reminders));
        $io->writeln(\sprintf($dryRun ? '%d reminders would be sent.' : '%d reminders sent.', $reminders));

        return Command::SUCCESS;
    }
}
