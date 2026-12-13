<?php

declare(strict_types=1);

namespace App\Geo\Console;

use App\Geo\Command\ImportTransportPoints;
use App\Geo\Exception\InvalidTransportPointsFile;
use App\Geo\ValueObject\ImportTransportPointsResult;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * Run once after each deploy's migrations, right after app:geo:import-towns (#85). Safe to
 * repeat. Fails only when the file cannot be read; bad rows are counted.
 */
#[AsCommand(name: 'app:geo:import-transport-points', description: 'Import stations, motorway exits and airports (idempotent)')]
final class ImportTransportPointsCommand
{
    public function __construct(
        private readonly MessageBusInterface $commandBus,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Path to the CSV (default: data/geo/transport_points.csv)')]
        ?string $file = null,
        #[Option('Count what would change, write nothing')]
        bool $dryRun = false,
    ): int {
        $file ??= $this->projectDir.'/data/geo/transport_points.csv';
        if (!is_file($file) || !is_readable($file)) {
            $io->error(\sprintf('The transport points file "%s" is not a readable file.', $file));

            return Command::FAILURE;
        }

        try {
            $result = $this->commandBus->dispatch(new ImportTransportPoints($file, $dryRun))->last(HandledStamp::class)?->getResult();
        } catch (HandlerFailedException $failure) {
            $previous = $failure->getPrevious();
            if (!$previous instanceof InvalidTransportPointsFile) {
                throw $failure;
            }
            $io->error($previous->getMessage());

            return Command::FAILURE;
        }
        \assert($result instanceof ImportTransportPointsResult);

        $prefix = $dryRun ? '[dry run] ' : '';
        foreach ($result->counts as $kind => $counts) {
            $io->writeln(\sprintf(
                '%s%s: %d created, %d updated, %d unchanged, %d deleted, %d invalid.',
                $prefix,
                $kind,
                $counts->created,
                $counts->updated,
                $counts->unchanged,
                $counts->deleted,
                $counts->invalid,
            ));
        }
        if ([] === $result->counts) {
            $io->writeln($prefix.'No valid row: nothing imported.');
        }
        if ($result->unknownKind > 0) {
            $io->writeln(\sprintf('%s%d rows with an unknown kind skipped.', $prefix, $result->unknownKind));
        }

        return Command::SUCCESS;
    }
}
