<?php

declare(strict_types=1);

namespace App\Billing\Console;

use App\Billing\Command\RefreshInvoices;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Run daily by `bin/cron-daily` with `--quiet`: the count is for a person at the console. A failure and every invoice
 * that the billing system does not know print a line anyway, and the exit code is 1, which is how the chain surfaces
 * it. Safe to repeat: a missed night is caught up by the next one.
 */
#[AsCommand(name: 'app:billing:refresh-invoices', description: 'Take over state and payments of every open invoice from the billing system')]
final class RefreshInvoicesCommand
{
    public function __construct(private readonly MessageBusInterface $commandBus)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            /** @var list<string> $unknown */
            $unknown = $this->commandBus->dispatch(new RefreshInvoices())->last(HandledStamp::class)?->getResult() ?? [];
        } catch (\Exception $failure) {
            $io->writeln(OutputFormatter::escape(self::reason($failure)), OutputInterface::VERBOSITY_QUIET);

            return Command::FAILURE;
        }

        foreach ($unknown as $number) {
            $io->writeln(OutputFormatter::escape(\sprintf('%s: not in the billing system any more.', $number)), OutputInterface::VERBOSITY_QUIET);
        }

        $io->writeln(\sprintf('Open invoices refreshed, %d not found.', \count($unknown)));

        return [] === $unknown ? Command::SUCCESS : Command::FAILURE;
    }

    private static function reason(\Exception $failure): string
    {
        return $failure instanceof HandlerFailedException
            ? (array_values($failure->getWrappedExceptions())[0] ?? $failure)->getMessage()
            : $failure->getMessage();
    }
}
