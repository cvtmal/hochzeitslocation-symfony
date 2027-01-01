<?php

declare(strict_types=1);

namespace App\Billing\Console;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Port\BillingAuthorization;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Run daily by `bin/cron-daily` with `--quiet`: without open invoices nothing else uses the connection, and an unused one
 * ends over there. A failure prints a line anyway, so an ended connection is known before somebody needs it.
 */
#[AsCommand(name: 'app:billing:keep-connection', description: 'Renew an unused connection to the billing system')]
final class KeepConnectionCommand
{
    public function __construct(private readonly BillingAuthorization $authorization)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $renewed = $this->authorization->keepAlive();
        } catch (BillingNotConfigured|BillingUnavailable $failure) {
            $io->writeln(OutputFormatter::escape($failure->getMessage()), OutputInterface::VERBOSITY_QUIET);

            return Command::FAILURE;
        }

        $io->writeln($renewed ? 'Connection renewed.' : 'Nothing to renew.');

        return Command::SUCCESS;
    }
}
