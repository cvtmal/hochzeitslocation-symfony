<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What `app:crm:download-listing-photos` did. The console shows `lines()` only: counts, never a place ID,
 * an author or an address. The rows are in the private report CSV and on the contact sheet.
 */
final readonly class ListingPhotoReport
{
    /**
     * @param array<string, int> $results  folders per result, in the order they first occurred
     * @param array<string, int> $requests `details`, `downloads`, `judgements`: what this run asked Google and the model
     */
    public function __construct(
        public bool $dryRun,
        public int $folders,
        public array $results,
        public array $requests,
        public ?string $reportFile,
        public ?string $sheetFile,
    ) {
    }

    public function failed(): int
    {
        $failed = 0;
        foreach ($this->results as $result => $count) {
            $failed += str_starts_with($result, 'failed') ? $count : 0;
        }

        return $failed;
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        $lines = [\sprintf('%sFolders: %d.', $this->dryRun ? 'Dry run: ' : '', $this->folders)];
        foreach ($this->results as $result => $count) {
            $lines[] = \sprintf('  %4d  %s', $count, $result);
        }
        $lines[] = \sprintf(
            'Requests: %d place details, %d photo downloads, %d picture checks.',
            $this->requests['details'] ?? 0,
            $this->requests['downloads'] ?? 0,
            $this->requests['judgements'] ?? 0,
        );
        if (null !== $this->reportFile) {
            $lines[] = 'Report: '.$this->reportFile;
        }
        if (null !== $this->sheetFile) {
            $lines[] = 'Contact sheet: '.$this->sheetFile;
        }

        return $lines;
    }
}
