<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What `app:crm:export-eventlokale-venues` did or, in a dry run, would do. The console shows `lines()`
 * and `notes` only: counts, keys and rule names, never a contact value. The rows are in the report CSV.
 */
final readonly class EventlokaleExportReport
{
    /**
     * @param array<string, int> $results rows per `EventlokaleResult` value
     * @param array<string, int> $reasons rows per reason of the rows not exported, most frequent first
     * @param array<string, int> $folders `created`, `updated`, `unchanged`, `overLimit`
     * @param array<string, int> $dropped dropped values per note
     * @param list<string>       $notes   `<key>: <reason>`
     */
    public function __construct(
        public bool $dryRun,
        public int $rows,
        public array $results,
        public array $reasons,
        public array $folders,
        public array $dropped,
        public array $notes,
        public string $reportFile,
    ) {
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        $lines = [\sprintf(
            '%sRows: %d. Export: %d, listed: %d, refused: %d, doubtful: %d, unusable: %d.',
            $this->dryRun ? 'Dry run: ' : '',
            $this->rows,
            $this->results[EventlokaleResult::Export->value] ?? 0,
            $this->results[EventlokaleResult::Listed->value] ?? 0,
            $this->results[EventlokaleResult::Refused->value] ?? 0,
            $this->results[EventlokaleResult::Doubtful->value] ?? 0,
            $this->results[EventlokaleResult::Unusable->value] ?? 0,
        )];
        $lines[] = \sprintf(
            'Folders: %d created, %d updated, %d unchanged, %d over the limit.',
            $this->folders['created'] ?? 0,
            $this->folders['updated'] ?? 0,
            $this->folders['unchanged'] ?? 0,
            $this->folders['overLimit'] ?? 0,
        );
        foreach ($this->reasons as $reason => $rows) {
            $lines[] = \sprintf('  %4d  %s', $rows, $reason);
        }
        foreach ($this->dropped as $note => $rows) {
            $lines[] = \sprintf('  %4d  %s', $rows, $note);
        }

        return $lines;
    }
}
