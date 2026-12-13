<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cms;

use App\Cms\PageTextSheet;
use App\Cms\ValueObject\PageTextRow;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PageTextSheetTest extends TestCase
{
    /** Row 1 of the snapshot (`docs/harness/workbook/Toni Texte.csv`), copied into the fixture. */
    private const string FIXTURE = __DIR__.'/../../Fixtures/Cms/toni-texte.csv';

    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/toni-texte-'.bin2hex(random_bytes(4)).'.csv';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function test_the_fixture_is_read_row_by_row(): void
    {
        $sheet = PageTextSheet::read(self::FIXTURE);
        $rows = $sheet->rows();

        self::assertCount(2, $rows);
        [$zuerich, $bern] = $rows;

        self::assertSame(2, $zuerich->line);
        self::assertTrue($zuerich->isFertig());
        self::assertSame('zuerich', $zuerich->slug());
        self::assertSame('Hochzeitslocation Zürich: Säle, Seen und Scheunen', $zuerich->title);
        self::assertSame('Hochzeitslocations in Zürich', $zuerich->h1);
        self::assertNotNull($zuerich->metaDescription);
        self::assertStringContainsString('[am See](/am-see)', (string) $zuerich->intro);
        self::assertCount(3, $zuerich->sections);
        self::assertSame("In der Altstadt feierst du mit kurzen Wegen für alle Gäste.\nViele Säle bieten Platz für 80 bis 150 Personen.", $zuerich->sections[0]['body']);
        self::assertStringContainsString('[am See](/am-see)', $zuerich->sections[1]['body']);
        self::assertSame([
            ['question' => 'Wie früh solltest du die Location reservieren?', 'answer' => 'Für einen Samstag im Sommer etwa ein bis zwei Jahre im Voraus.'],
            ['question' => 'Gibt es Locations direkt am Wasser?', 'answer' => 'Ja, schau dir die Locations [am See](/am-see) an.'],
        ], $zuerich->faq);
        self::assertSame([], $zuerich->problems);

        self::assertSame(3, $bern->line);
        self::assertFalse($bern->isFertig());
        self::assertSame('bern', $bern->slug());
        self::assertNull($sheet->blankLine());
        self::assertSame(0, $sheet->ignoredAfterBlank());
    }

    public function test_the_faq_of_the_snapshot_shape_is_split(): void
    {
        self::assertSame([
            ['question' => 'Wie früh?', 'answer' => 'Zwei Jahre vorher.'],
            ['question' => 'Wie gross?', 'answer' => "Eine Zeile.\nUnd noch eine."],
        ], PageTextSheet::faq("Wie früh?\nZwei Jahre vorher.\n\nWie gross?\nEine Zeile.\nUnd noch eine."));
    }

    public function test_crlf_and_extra_blank_lines_do_not_matter(): void
    {
        self::assertSame([
            ['question' => 'Wie früh?', 'answer' => 'Zwei Jahre vorher.'],
            ['question' => 'Wie gross?', 'answer' => 'Gross genug.'],
        ], PageTextSheet::faq("\r\n  Wie früh?\r\nZwei Jahre vorher.\r\n\r\n \r\n\r\nWie gross?  \r\nGross genug.\r\n\r\n"));
    }

    public function test_a_block_without_a_question_is_a_further_paragraph_of_the_answer(): void
    {
        self::assertSame([
            ['question' => 'Was kostet es?', 'answer' => "Das kommt darauf an.\n\nFrag am besten [direkt](/kontakt) nach."],
        ], PageTextSheet::faq("Was kostet es?\nDas kommt darauf an.\n\nFrag am besten [direkt](/kontakt) nach."));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unsplittable(): iterable
    {
        yield 'text before the first question' => ["Kein Fragezeichen hier\n\nWie früh?\nZwei Jahre."];
        yield 'no question at all' => ['Kein Fragezeichen hier'];
        yield 'a question without an answer' => ["Wie früh?\nZwei Jahre.\n\nWie gross?"];
        yield 'two questions in a row' => ["Wie früh?\n\nWie gross?\nGross genug."];
    }

    #[DataProvider('unsplittable')]
    public function test_an_unsplittable_faq_is_null(string $cell): void
    {
        self::assertNull(PageTextSheet::faq($cell));
    }

    public function test_an_empty_faq_is_an_empty_list(): void
    {
        self::assertSame([], PageTextSheet::faq(''));
        self::assertSame([], PageTextSheet::faq(" \n\n "));
    }

    public function test_an_unsplittable_faq_is_a_problem_of_its_row(): void
    {
        $this->write([self::row([PageTextSheet::FAQ => 'Kein Fragezeichen hier'])]);

        $row = PageTextSheet::read($this->file)->rows()[0];

        self::assertNull($row->faq);
        self::assertSame(['FAQ could not be split'], $row->problems);
        self::assertSame('Ein Titel', $row->title);
    }

    public function test_a_half_section_is_skipped_with_its_problem(): void
    {
        $this->write([self::row([
            16 => 'Erster Abschnitt', 17 => 'Erster Text',
            18 => 'Nur ein Titel',
            21 => 'Nur ein Text',
        ])]);

        $row = PageTextSheet::read($this->file)->rows()[0];

        self::assertSame([['heading' => 'Erster Abschnitt', 'body' => 'Erster Text']], $row->sections);
        self::assertSame(['section 2 has a heading without text', 'section 3 has a text without heading'], $row->problems);
    }

    public function test_sections_are_compacted_in_sheet_order_and_empty_texts_are_null(): void
    {
        $this->write([self::row([PageTextSheet::TITLE => '  ', 20 => ' Dritter ', 21 => " Text\r\nmit Umbruch "])]);

        $row = PageTextSheet::read($this->file)->rows()[0];

        self::assertNull($row->title);
        self::assertNull($row->intro);
        self::assertSame([['heading' => 'Dritter', 'body' => "Text\nmit Umbruch"]], $row->sections);
        self::assertSame([], $row->faq);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function urls(): iterable
    {
        yield 'region' => ['/zuerich', 'zuerich'];
        yield 'trailing slash' => ['/zuerich/', 'zuerich'];
        yield 'combination' => ['/zuerich/hochzeitssaal', 'zuerich/hochzeitssaal'];
        yield 'spaces' => ['  /bodensee  ', 'bodensee'];
        yield 'no case folding' => ['/Zuerich', 'Zuerich'];
        yield 'home page' => ['/', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('urls')]
    public function test_the_url_names_the_slug(string $url, ?string $slug): void
    {
        self::assertSame($slug, self::rowWith(url: $url)->slug());
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function statuses(): iterable
    {
        yield 'fertig' => ['fertig', true];
        yield 'case and spaces' => [' Fertig ', true];
        yield 'review' => ['Review', false];
        yield 'offen' => ['offen', false];
        yield 'empty' => ['', false];
    }

    #[DataProvider('statuses')]
    public function test_only_fertig_is_fertig(string $status, bool $fertig): void
    {
        self::assertSame($fertig, self::rowWith(status: $status)->isFertig());
    }

    public function test_the_rows_after_the_first_blank_row_are_ignored_and_counted(): void
    {
        $this->write([self::row([]), self::row([PageTextSheet::URL => '/bern']), array_fill(0, 28, ' '), ['Anmerkung'], self::row([])]);

        $sheet = PageTextSheet::read($this->file);

        self::assertSame(['/zuerich', '/bern'], array_map(static fn (PageTextRow $row): string => $row->url, $sheet->rows()));
        self::assertSame(4, $sheet->blankLine());
        self::assertSame(2, $sheet->ignoredAfterBlank());
    }

    public function test_a_short_row_is_padded(): void
    {
        $this->write([['fertig', '', '', '', '/zuerich', '', '', '', '', '', 'Kurz']]);

        $row = PageTextSheet::read($this->file)->rows()[0];

        self::assertSame('Kurz', $row->title);
        self::assertNull($row->h1);
        self::assertSame([], $row->sections);
        self::assertSame([], $row->faq);
    }

    public function test_a_byte_order_mark_is_accepted(): void
    {
        $this->write([self::row([])]);
        file_put_contents($this->file, "\u{FEFF}".file_get_contents($this->file));

        self::assertSame('zuerich', PageTextSheet::read($this->file)->rows()[0]->slug());
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function wrongHeaders(): iterable
    {
        yield 'status' => [PageTextSheet::STATUS, 'Zustand'];
        yield 'url' => [PageTextSheet::URL, 'Hauptkeyword'];
        yield 'title' => [PageTextSheet::TITLE, 'Zeichen Title'];
        yield 'h1' => [PageTextSheet::H1, 'H2'];
        yield 'faq' => [PageTextSheet::FAQ, 'Interne Links'];
    }

    #[DataProvider('wrongHeaders')]
    public function test_a_wrong_header_is_refused(int $column, string $text): void
    {
        $header = self::header();
        $header[$column] = $text;
        $this->write([self::row([])], $header);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is not the «Toni Texte» sheet');

        PageTextSheet::read($this->file);
    }

    public function test_an_empty_file_is_refused(): void
    {
        file_put_contents($this->file, '');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is not the «Toni Texte» sheet');

        PageTextSheet::read($this->file);
    }

    public function test_a_missing_file_is_refused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot read');

        PageTextSheet::read($this->file);
    }

    private static function rowWith(string $status = 'fertig', string $url = '/zuerich'): PageTextRow
    {
        return new PageTextRow(2, $status, $url, null, null, null, null, [], [], []);
    }

    /**
     * The fixture's header, the snapshot's row 1.
     *
     * @return list<string>
     */
    private static function header(): array
    {
        $handle = fopen(self::FIXTURE, 'r');
        self::assertNotFalse($handle);
        $header = fgetcsv($handle, null, ',', '"', '');
        fclose($handle);
        self::assertIsArray($header);

        return array_map(static fn (?string $cell): string => (string) $cell, $header);
    }

    /**
     * A row of 28 cells: `fertig`, `/zuerich`, a title, the given cells by column index.
     *
     * @param array<int, string> $cells
     *
     * @return array<int, string>
     */
    private static function row(array $cells): array
    {
        $cells += [PageTextSheet::STATUS => 'fertig', PageTextSheet::URL => '/zuerich', PageTextSheet::TITLE => 'Ein Titel'];
        $row = array_fill(0, 28, '');
        foreach ($cells as $index => $value) {
            $row[$index] = $value;
        }

        return $row;
    }

    /**
     * @param list<array<int, string>> $rows
     * @param array<int, string>|null  $header
     */
    private function write(array $rows, ?array $header = null): void
    {
        $handle = fopen($this->file, 'w');
        self::assertNotFalse($handle);
        foreach ([$header ?? self::header(), ...$rows] as $cells) {
            fputcsv($handle, $cells, ',', '"', '', "\r\n");
        }
        fclose($handle);
    }
}
