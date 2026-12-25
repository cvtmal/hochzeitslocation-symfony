<?php

declare(strict_types=1);

namespace App\Crm\Console;

use App\Crm\ListingPhotoDownloader;
use App\Crm\ListingPhotoJudge;
use App\Crm\ListingPhotoSource;
use App\Venues\Exception\InvalidWixExport;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Owner-run: one Google Maps photo for every listing folder of the eventlokale batch whose venue has a
 * Google place ID (owner decisions of 2026-12-25: downloaded once, served from our server, the photo must
 * show the location, one look for all, no credit on the site; the owner clears the permission). It reads
 * the place IDs from the database it is pointed at and writes files only; `app:venues:import
 * <path>/eventlokale-listings` then brings the photos in.
 *
 * GOOGLE_PLACES_API_KEY and ANTHROPIC_API_KEY come from the shell, never from a file. With --no-model the
 * second key is not needed: the run leaves a preview of each venue's next candidate in the cache and
 * reads the verdict files a person or a session wrote beside them (`ListingPhotoDownloader`). The report
 * <path>/owner/listing-photos-report.csv (author and source link of every picture, a `reject` column) and
 * the contact sheet <path>/owner/listing-photos.html stay git-ignored. The console prints counts only.
 */
#[AsCommand(name: 'app:crm:download-listing-photos', description: 'Download one checked Google photo per eventlokale listing folder (owner-run, Google Places and a vision model)')]
final class DownloadListingPhotosCommand
{
    public function __construct(
        private readonly ListingPhotoDownloader $downloader,
        private readonly ListingPhotoSource $source,
        private readonly ListingPhotoJudge $judge,
        #[Autowire('%app.content_root%')]
        private readonly string $contentRoot,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('The content root that holds eventlokale-listings/ and owner/ (default: CONTENT_ROOT)')]
        ?string $path = null,
        #[Option('Count what would be asked; no request, no file')]
        bool $dryRun = false,
        #[Option('Ask Google and the model for this many venues at most')]
        ?int $limit = null,
        #[Option('Drop the Google photo from every folder; the next import removes it from the site')]
        bool $remove = false,
        #[Option('Write every chosen picture again from its cached original, with the current look; no request, no key')]
        bool $relook = false,
        #[Option('Never ask the model: write a preview of the next unchecked candidate and read <index>.verdict.json files from the cache')]
        bool $noModel = false,
    ): int {
        if (null !== $limit && $limit < 0) {
            $io->error('--limit cannot be negative.');

            return Command::FAILURE;
        }
        if (($remove && $relook) || (($remove || $relook) && null !== $limit)) {
            $io->error('--remove and --relook stand alone: not with each other, not with --limit.');

            return Command::FAILURE;
        }
        $root = rtrim($path ?? $this->contentRoot, '/');

        try {
            if ($remove) {
                $io->writeln(\sprintf('%s%d folders had a Google photo.', $dryRun ? 'Dry run: ' : 'Removed: ', $this->downloader->remove($root, $dryRun)));

                return Command::SUCCESS;
            }
            if ($relook) {
                $io->writeln(\sprintf('%s%d pictures written again from the cache.', $dryRun ? 'Dry run: ' : 'Look applied: ', $this->downloader->relook($root, $dryRun)));

                return Command::SUCCESS;
            }
            if (!$dryRun && !$this->source->hasKey()) {
                $io->error('GOOGLE_PLACES_API_KEY is not set. Put it in the shell, not in a file.');

                return Command::FAILURE;
            }
            if (!$dryRun && !$noModel && !$this->judge->hasKey()) {
                $io->error('ANTHROPIC_API_KEY is not set. Put it in the shell, not in a file, or run with --no-model.');

                return Command::FAILURE;
            }
            $report = $this->downloader->run($root, $dryRun, $limit, !$noModel);
        } catch (InvalidWixExport|\RuntimeException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        foreach ($report->lines() as $line) {
            $io->writeln(OutputFormatter::escape($line));
        }

        return 0 === $report->failed() ? Command::SUCCESS : Command::FAILURE;
    }
}
