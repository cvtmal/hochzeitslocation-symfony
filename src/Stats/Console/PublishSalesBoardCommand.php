<?php

declare(strict_types=1);

namespace App\Stats\Console;

use App\Stats\FlipnoteClient;
use App\Stats\SalesBoard;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Run nightly by cron after the statistics ingest. Writes nothing to the database.
 */
#[AsCommand(name: 'app:stats:sales-board', description: 'Publish the sales figures to the Flipnote board')]
final class PublishSalesBoardCommand
{
    public function __construct(
        private readonly SalesBoard $board,
        private readonly FlipnoteClient $flipnote,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Option(description: 'Print the board and send nothing')]
        bool $dryRun = false,
    ): int {
        if ($dryRun) {
            foreach ($this->board->screens() as $screen) {
                $io->writeln([...$screen, str_repeat('-', 22)]);
            }

            return Command::SUCCESS;
        }

        if (!$this->flipnote->isConfigured()) {
            $io->writeln('No Flipnote board configured, nothing published.');

            return Command::SUCCESS;
        }

        $this->flipnote->publish($this->board->screens());
        $io->writeln('Sales board published.');

        return Command::SUCCESS;
    }
}
