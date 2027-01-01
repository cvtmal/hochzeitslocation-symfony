<?php

declare(strict_types=1);

namespace App\Billing\Console;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Port\BillingSystem;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Only reads from the billing system.
 */
#[AsCommand(name: 'app:billing:check', description: 'Check the connection to the billing system and list the ids to configure')]
final class CheckBillingCommand
{
    public function __construct(private readonly BillingSystem $billing)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        try {
            $check = $this->billing->check();
        } catch (BillingNotConfigured|BillingUnavailable|BillingRequestRefused $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->writeln(OutputFormatter::escape(\sprintf('Connected to %s as %s.', $check->account, $check->user)));

        $wrong = [];
        foreach ($check->settings as $setting) {
            $io->section(\sprintf('%s = %s', $setting->variable, '' === $setting->value ? '(empty)' : OutputFormatter::escape($setting->value)));
            foreach ($setting->choices as $id => $label) {
                $io->writeln(\sprintf('  %s  %s', $id, OutputFormatter::escape($label)));
            }
            if (!isset($setting->choices[$setting->value])) {
                $wrong[] = $setting->variable;
            }
        }

        if ([] !== $wrong) {
            $io->error(\sprintf('Set these to an id from their list: %s', implode(', ', $wrong)));

            return Command::FAILURE;
        }

        $io->success('The billing system is ready.');

        return Command::SUCCESS;
    }
}
