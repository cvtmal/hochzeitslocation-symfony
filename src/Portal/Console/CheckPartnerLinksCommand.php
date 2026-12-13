<?php

declare(strict_types=1);

namespace App\Portal\Console;

use App\Portal\Command\RecordPartnerLinkCheck;
use App\Portal\PartnerLinkChecker;
use App\Portal\ReadModel\PartnerSubmissionQueue;
use App\Portal\ValueObject\PartnerLinkState;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;

/**
 * Run nightly by `bin/cron-daily` with `--quiet` (#84, R-51): every partner that is not rejected, the least recently
 * checked first, at most `PartnerSubmissionQueue::LINK_CHECK_LIMIT` a night. A site that cannot be reached is "not
 * found", not a failure; only a failed write prints `<id>: <reason>` and makes the exit code 1. `--dry-run` checks and
 * prints each site's finding without writing anything.
 */
#[AsCommand(name: 'app:portal:check-partner-links', description: 'Look for a link to this site on every partner website')]
final class CheckPartnerLinksCommand
{
    public function __construct(
        private readonly PartnerSubmissionQueue $queue,
        private readonly PartnerLinkChecker $checker,
        private readonly MessageBusInterface $commandBus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Check and print each finding without recording it')]
        bool $dryRun = false,
    ): int {
        $found = 0;
        $notFound = 0;
        $failed = 0;
        foreach ($this->queue->dueForLinkCheck() as $row) {
            $state = $this->checker->check($row['website']);
            PartnerLinkState::Found === $state ? ++$found : ++$notFound;

            if ($dryRun) {
                $io->writeln(\sprintf('%s: %s', $row['website'], PartnerLinkState::Found === $state ? 'gefunden' : 'nicht gefunden'));

                continue;
            }

            try {
                $this->commandBus->dispatch(new RecordPartnerLinkCheck($row['id'], $state, $this->clock->now()));
            } catch (\Exception $failure) {
                ++$failed;
                $io->writeln(\sprintf('%s: %s', $row['id'], self::reason($failure)), OutputInterface::VERBOSITY_QUIET);
            }
        }

        $io->writeln(\sprintf('%d geprüft, %d gefunden, %d nicht gefunden.', $found + $notFound, $found, $notFound));

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }

    private static function reason(\Exception $failure): string
    {
        return $failure instanceof HandlerFailedException
            ? (array_values($failure->getWrappedExceptions())[0] ?? $failure)->getMessage()
            : $failure->getMessage();
    }
}
