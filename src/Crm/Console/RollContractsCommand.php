<?php

declare(strict_types=1);

namespace App\Crm\Console;

use App\Crm\Command\RollContract;
use App\Crm\ReadModel\RenewalsQuery;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Run daily by `bin/cron-daily` with `--quiet`, after `app:crm:renewal-tasks` (S41). Like that one: the counts are for a
 * person at the console, a failure line `<id>: <reason>` prints anyway and the exit code is 1, one dispatch per deal, so
 * one failure costs one deal. Safe to repeat: a contract that rolled ends after today, and a missed night is made up by
 * the next.
 */
#[AsCommand(name: 'app:crm:roll-contracts', description: 'Move every contract nobody cancelled into its next term on its end date')]
final class RollContractsCommand
{
    public function __construct(
        private readonly RenewalsQuery $renewals,
        private readonly MessageBusInterface $commandBus,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option('Count the contracts without writing anything')]
        bool $dryRun = false,
    ): int {
        $ids = $this->renewals->toRoll();
        if ($dryRun) {
            $io->writeln(\sprintf('%d contracts to roll.', \count($ids)));

            return Command::SUCCESS;
        }

        $rolled = 0;
        $skipped = 0;
        $failed = 0;
        foreach ($ids as $id) {
            try {
                $moved = $this->commandBus->dispatch(new RollContract($id))->last(HandledStamp::class)?->getResult();
                $moved ? ++$rolled : ++$skipped;
            } catch (\Exception $failure) {
                ++$failed;
                $io->writeln(\sprintf('%s: %s', $id, self::reason($failure)), OutputInterface::VERBOSITY_QUIET);
            }
        }

        $io->writeln(\sprintf('%d contracts rolled, %d skipped, %d failed.', $rolled, $skipped, $failed));

        return 0 === $failed ? Command::SUCCESS : Command::FAILURE;
    }

    private static function reason(\Exception $failure): string
    {
        return $failure instanceof HandlerFailedException
            ? (array_values($failure->getWrappedExceptions())[0] ?? $failure)->getMessage()
            : $failure->getMessage();
    }
}
