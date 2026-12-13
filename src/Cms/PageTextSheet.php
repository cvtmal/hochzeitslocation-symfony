<?php

declare(strict_types=1);

namespace App\Cms;

use App\Cms\ValueObject\PageTextRow;

/**
 * Reads Toni's «Toni Texte» sheet saved as CSV (#75): per landing-page URL the title, meta
 * description, H1, intro, three sections and the FAQ. The requirement names the columns by
 * letter, so they are read by position; the header guards that the file is that sheet. The
 * page rows end at the first row whose cells are all empty: the notes below it are ignored
 * and only counted.
 *
 * Line breaks inside a cell are stored as `\n` whatever the export wrote. The FAQ cell holds
 * entries separated by a blank line, the question on the first line (ending with `?`), the
 * answer on the following lines; `faq()` splits it.
 */
final class PageTextSheet
{
    public const int STATUS = 0;
    public const int URL = 4;
    public const int TITLE = 10;
    public const int META = 12;
    public const int H1 = 14;
    public const int INTRO = 15;
    /** Heading and text column of each section, in page order. */
    public const array SECTIONS = [[16, 17], [18, 19], [20, 21]];
    public const int FAQ = 22;
    /** The problem of a row whose FAQ cell `faq()` could not split. */
    public const string FAQ_NOT_SPLIT = 'FAQ could not be split';

    /** Header cells that must be equal to the text. */
    private const array HEADER_EQUALS = [self::STATUS => 'Status', self::URL => 'URL', self::H1 => 'H1'];
    /** Header cells that must start with the text (the sheet adds hints in brackets). */
    private const array HEADER_STARTS = [self::TITLE => 'Title', self::META => 'Meta', self::INTRO => 'Einleitung', self::FAQ => 'FAQ'];

    /**
     * @param list<PageTextRow> $rows
     */
    private function __construct(
        private readonly array $rows,
        private readonly ?int $blankLine,
        private readonly int $ignoredAfterBlank,
    ) {
    }

    /**
     * @throws \RuntimeException when the file cannot be read or its header is not the sheet's
     */
    public static function read(string $path): self
    {
        $handle = is_file($path) && is_readable($path) ? fopen($path, 'r') : false;
        if (false === $handle) {
            throw new \RuntimeException(\sprintf('Cannot read "%s".', $path));
        }

        try {
            // A spreadsheet may save the file with a byte order mark. It is skipped before parsing,
            // because fgetcsv() does not see a quoted first cell behind it.
            if ("\xEF\xBB\xBF" !== fread($handle, 3)) {
                rewind($handle);
            }
            $header = fgetcsv($handle, null, ',', '"', '');
            if (!\is_array($header) || !self::isSheetHeader($header)) {
                throw new \RuntimeException(\sprintf('"%s" is not the «Toni Texte» sheet: its first row does not name Status (A), URL (E), Title (K), Meta (M), H1 (O), Einleitung (P) and FAQ (W).', $path));
            }

            $rows = [];
            $blankLine = null;
            $ignored = 0;
            $line = 1;
            while (false !== ($cells = fgetcsv($handle, null, ',', '"', ''))) {
                ++$line;
                if (null !== $blankLine) {
                    ++$ignored;
                    continue;
                }
                $cells = array_map(static fn (?string $cell): string => self::lines((string) $cell), $cells);
                if ('' === trim(implode('', $cells))) {
                    $blankLine = $line;
                    continue;
                }
                $rows[] = self::row($line, $cells);
            }

            return new self($rows, $blankLine, $ignored);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return list<PageTextRow>
     */
    public function rows(): array
    {
        return $this->rows;
    }

    /** The sheet row number of the first all-empty row, null when the data runs to the end. */
    public function blankLine(): ?int
    {
        return $this->blankLine;
    }

    /** How many rows follow the first all-empty row (notes); never read. */
    public function ignoredAfterBlank(): int
    {
        return $this->ignoredAfterBlank;
    }

    /**
     * The entries of an FAQ cell, `[]` for an empty one, null when it cannot be split: text
     * before the first question, or a question without an answer. Blocks are separated by
     * blank lines; a block whose first line ends with `?` starts an entry, any other block is
     * a further paragraph of the answer before it.
     *
     * @return list<array{question: string, answer: string}>|null
     */
    public static function faq(string $cell): ?array
    {
        $cell = trim(self::lines($cell));
        if ('' === $cell) {
            return [];
        }

        $entries = [];
        foreach (preg_split('/\n[ \t]*\n/', $cell) ?: [] as $block) {
            $block = trim($block);
            if ('' === $block) {
                continue;
            }
            $lines = explode("\n", $block);
            $first = trim($lines[0]);
            if (str_ends_with($first, '?')) {
                $entries[] = ['question' => $first, 'answer' => trim(implode("\n", \array_slice($lines, 1)))];

                continue;
            }
            if ([] === $entries) {
                return null;
            }
            $last = \count($entries) - 1;
            $entries[$last]['answer'] = ltrim($entries[$last]['answer']."\n\n".$block);
        }

        foreach ($entries as $entry) {
            if ('' === $entry['answer']) {
                return null;
            }
        }

        return $entries;
    }

    /**
     * @param array<int, string|null> $header
     */
    private static function isSheetHeader(array $header): bool
    {
        foreach (self::HEADER_EQUALS as $index => $text) {
            if ($text !== trim((string) ($header[$index] ?? ''))) {
                return false;
            }
        }
        foreach (self::HEADER_STARTS as $index => $text) {
            if (!str_starts_with(trim((string) ($header[$index] ?? '')), $text)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, string> $cells
     */
    private static function row(int $line, array $cells): PageTextRow
    {
        $cell = static fn (int $index): string => trim($cells[$index] ?? '');
        $text = static fn (int $index): ?string => '' === $cell($index) ? null : $cell($index);
        $problems = [];

        $sections = [];
        foreach (self::SECTIONS as $number => [$headingColumn, $bodyColumn]) {
            $heading = $cell($headingColumn);
            $body = $cell($bodyColumn);
            if ('' !== $heading && '' !== $body) {
                $sections[] = ['heading' => $heading, 'body' => $body];
            } elseif ('' !== $heading) {
                $problems[] = \sprintf('section %d has a heading without text', $number + 1);
            } elseif ('' !== $body) {
                $problems[] = \sprintf('section %d has a text without heading', $number + 1);
            }
        }

        $faq = self::faq($cell(self::FAQ));
        if (null === $faq) {
            $problems[] = self::FAQ_NOT_SPLIT;
        }

        return new PageTextRow(
            line: $line,
            status: $cell(self::STATUS),
            url: $cell(self::URL),
            title: $text(self::TITLE),
            metaDescription: $text(self::META),
            h1: $text(self::H1),
            intro: $text(self::INTRO),
            sections: $sections,
            faq: $faq,
            problems: $problems,
        );
    }

    /** CRLF and a lone CR as LF. */
    private static function lines(string $value): string
    {
        return str_replace(["\r\n", "\r"], "\n", $value);
    }
}
