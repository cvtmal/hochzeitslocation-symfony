<?php

declare(strict_types=1);

namespace App\Crm\Console;

use App\Crm\EventlokaleCache;
use App\Crm\EventlokaleVenueExporter;
use App\Crm\Exception\InvalidCustomerSheet;
use App\Venues\Exception\InvalidWixExport;
use App\Venues\ValueObject\VenueStatus;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Owner-run: a Gratis listing folder for every wedding venue of the eventlokale crawl that the site does
 * not have yet, under <path>/eventlokale-listings/venues/ (owner decision of 2026-12-25, which replaces
 * the older rule that the crawl stays out of production). It reads the database it is pointed at and
 * writes files only; `app:venues:import <path>/eventlokale-listings` brings them in, never with --prune.
 *
 * Every crawl row gets a line in <path>/owner/eventlokale-venues-report.csv, in a dry run too. The console
 * holds counts, keys and rule names, never a name or a contact value.
 */
#[AsCommand(name: 'app:crm:export-eventlokale-venues', description: 'Write a listing folder for every crawled eventlokale wedding venue the site does not have (owner-run)')]
final class ExportEventlokaleVenuesCommand
{
    public function __construct(
        private readonly EventlokaleVenueExporter $exporter,
        #[Autowire('%app.content_root%')]
        private readonly string $contentRoot,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The content root that holds eventlokale/ and owner/ (default: CONTENT_ROOT)')]
        ?string $path = null,
        #[Option('Report what would be written; write nothing but the report file')]
        bool $dryRun = false,
        #[Option('Write this many folders at most, by eventlokale id')]
        ?int $limit = null,
        #[Option('published (default) or unpublished: the status every folder gets')]
        string $status = 'published',
    ): int {
        $venueStatus = VenueStatus::tryFrom($status);
        if (null === $venueStatus) {
            $io->error('--status is published or unpublished.');

            return Command::FAILURE;
        }
        if (null !== $limit && $limit < 0) {
            $io->error('--limit cannot be negative.');

            return Command::FAILURE;
        }
        $root = rtrim($path ?? $this->contentRoot, '/');
        if (!(new EventlokaleCache($root))->hasIndex()) {
            $io->error(\sprintf('No venue list in %s/eventlokale/: run app:crm:crawl-eventlokale first.', $root));

            return Command::FAILURE;
        }

        try {
            $report = $this->exporter->export($root, $dryRun, $limit, $venueStatus);
        } catch (InvalidCustomerSheet|InvalidWixExport $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        foreach ([...$report->lines(), ...$report->notes] as $line) {
            $io->writeln(OutputFormatter::escape($line));
        }
        $io->writeln(OutputFormatter::escape('Report: '.$report->reportFile));
        $io->writeln(OutputFormatter::escape('Folders: '.EventlokaleVenueExporter::listingsRoot($root).'/venues'));

        return Command::SUCCESS;
    }
}
