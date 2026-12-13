<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Venues\ClassificationSheet;
use App\Venues\ValueObject\ClassificationRow;
use App\Venues\ValueObject\VenueKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ClassificationSheetTest extends TestCase
{
    /** Row 1 of the owner's sheet (`docs/harness/workbook/Location-Zuordnung.csv`). */
    private const array HEADER = [
        'Location', 'Slug (alt = neu)', 'Alte Kategorie', 'Heute neu (Gebäudeart)', 'Haupt-Art (final)', 'Weitere Arten (max. 3)',
        'Lage', 'Stil (Vorschlag)', 'Region alt', 'Preis', 'Sitzplätze', 'Stehplätze', 'Ambiente (alt)', 'Herkunft',
        'Neue URL (final)', 'Weiterleitung von (alte URLs)',
    ];

    private const string FIXTURE = __DIR__.'/../../Fixtures/Venues/location-zuordnung.csv';

    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/location-zuordnung-'.bin2hex(random_bytes(4)).'.csv';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function test_the_fixture_is_read_row_by_row(): void
    {
        $rows = ClassificationSheet::read(self::FIXTURE)->rows();

        self::assertSame([
            [2, 'test-saal-am-see', 'test-saal-am-see', 'Luzern', 'hall', [], ['lake', 'city'], ['romantic'], []],
            [3, 'test-hof', 'test-hof', 'Thurgau', 'farm_barn', ['restaurant', 'garden_pavilion'], ['countryside'], [], []],
            [4, 'alte-adresse-und-co', 'test-weingut', 'Wallis', 'winery', ['restaurant'], ['countryside'], ['natural', 'rustic'], []],
            [5, 'gibt-es-nicht', null, 'Zürich', 'hotel', [], ['city'], ['modern'], []],
            [6, 'test-schloss', 'test-schloss', 'Bern', 'castle', [], [], ['historic'], ["column G: unknown value 'Am Meer'"]],
            [7, 'test-alp', 'test-alp', 'Graubünden', 'mountain_lodge', ['hotel', 'restaurant'], ['mountains'], ['natural'], []],
        ], array_map(self::flat(...), $rows));
    }

    public function test_the_rows_after_the_first_blank_row_are_ignored_and_counted(): void
    {
        $sheet = ClassificationSheet::read(self::FIXTURE);

        self::assertCount(6, $sheet->rows());
        self::assertSame(8, $sheet->blankLine());
        self::assertSame(2, $sheet->ignoredAfterBlank());
    }

    public function test_without_a_blank_row_every_row_is_data(): void
    {
        $this->write([self::row(['Slug (alt = neu)' => 'a']), self::row(['Slug (alt = neu)' => 'b'])]);

        $sheet = ClassificationSheet::read($this->file);

        self::assertSame(['a', 'b'], array_map(static fn (ClassificationRow $row): string => $row->slug, $sheet->rows()));
        self::assertNull($sheet->blankLine());
        self::assertSame(0, $sheet->ignoredAfterBlank());
    }

    #[DataProvider('labels')]
    public function test_every_label_maps_to_its_code(string $column, string $label, string $code): void
    {
        $this->write([self::row(['Haupt-Art (final)' => 'Kind' === $column ? $label : 'Hotel', 'Lage' => 'Lage' === $column ? $label : '', 'Stil (Vorschlag)' => 'Stil' === $column ? $label : ''])]);

        $row = ClassificationSheet::read($this->file)->rows()[0];

        self::assertSame([], $row->problems);
        match ($column) {
            'Kind' => self::assertSame(VenueKind::from($code), $row->mainKind),
            'Lage' => self::assertSame([$code], $row->settings),
            'Stil' => self::assertSame([$code], $row->styles),
            default => self::fail('Unknown column '.$column),
        };
    }

    /**
     * The labels of `translations/venues+intl-icu.de.yaml` (`term.kind.*`, `term.setting.*`, `term.style.*`).
     *
     * @return iterable<string, array{string, string, string}>
     */
    public static function labels(): iterable
    {
        $groups = [
            'Kind' => [
                'Hochzeitssaal & Eventlokal' => 'hall', 'Restaurant & Gasthof' => 'restaurant', 'Hotel' => 'hotel', 'Schloss & Burg' => 'castle',
                'Bauernhof & Scheune' => 'farm_barn', 'Weingut' => 'winery', 'Villa & Herrenhaus' => 'villa', 'Schiff' => 'ship',
                'Industrie & Loft' => 'industrial_loft', 'Garten & Pavillon' => 'garden_pavilion', 'Berghaus & Alp' => 'mountain_lodge',
                'Kloster & Kapelle' => 'monastery_chapel', 'Besondere Location' => 'special',
            ],
            'Lage' => [
                'Am Fluss' => 'river', 'Am See' => 'lake', 'Auf dem Land' => 'countryside', 'In den Bergen' => 'mountains',
                'In der Stadt' => 'city', 'Im Wald' => 'forest',
            ],
            'Stil' => [
                'Romantisch' => 'romantic', 'Rustikal' => 'rustic', 'Elegant' => 'elegant', 'Modern' => 'modern', 'Industrial' => 'industrial',
                'Historisch' => 'historic', 'Naturnah' => 'natural', 'Boho' => 'boho', 'Vintage' => 'vintage',
            ],
        ];
        foreach ($groups as $column => $labels) {
            foreach ($labels as $label => $code) {
                yield $column.' '.$label => [$column, $label, $code];
            }
        }
    }

    public function test_case_and_spaces_are_ignored(): void
    {
        $this->write([self::row([
            'Haupt-Art (final)' => '  schloss  &  BURG ',
            'Weitere Arten (max. 3)' => " hotel ,\u{00A0}Restaurant &\u{00A0}Gasthof",
            'Lage' => 'AM SEE',
            'Stil (Vorschlag)' => "naturnah\n",
        ])]);

        $row = ClassificationSheet::read($this->file)->rows()[0];

        self::assertSame([VenueKind::Castle, ['hotel', 'restaurant'], ['lake'], ['natural'], []], [$row->mainKind, $row->kinds, $row->settings, $row->styles, $row->problems]);
    }

    public function test_semicolons_split_too_and_a_repeated_value_counts_once(): void
    {
        $this->write([self::row([
            'Weitere Arten (max. 3)' => 'Weingut; Schiff, weingut;;',
            'Lage' => 'In der Stadt; Am Fluss, In der Stadt',
            'Stil (Vorschlag)' => 'Modern,,Elegant',
        ])]);

        $row = ClassificationSheet::read($this->file)->rows()[0];

        self::assertSame([['winery', 'ship'], ['city', 'river'], ['modern', 'elegant'], []], [$row->kinds, $row->settings, $row->styles, $row->problems]);
    }

    public function test_an_unknown_value_is_a_problem_with_its_column_letter(): void
    {
        $this->write([self::row(['Weitere Arten (max. 3)' => 'Weingut, Zelt', 'Lage' => 'Am Meer', 'Stil (Vorschlag)' => 'Barock, Modern'])]);

        $row = ClassificationSheet::read($this->file)->rows()[0];

        self::assertSame([
            "column F: unknown value 'Zelt'",
            "column G: unknown value 'Am Meer'",
            "column H: unknown value 'Barock'",
        ], $row->problems);
        self::assertSame([['winery'], [], ['modern']], [$row->kinds, $row->settings, $row->styles]);
        self::assertTrue($row->hasProblems());
    }

    public function test_an_empty_haupt_art_is_a_problem(): void
    {
        $this->write([self::row(['Haupt-Art (final)' => ' '])]);

        $row = ClassificationSheet::read($this->file)->rows()[0];

        self::assertNull($row->mainKind);
        self::assertSame(['column E: Haupt-Art missing'], $row->problems);
    }

    public function test_an_unknown_haupt_art_is_a_problem(): void
    {
        $this->write([self::row(['Haupt-Art (final)' => 'Hotel, Restaurant & Gasthof'])]);

        $row = ClassificationSheet::read($this->file)->rows()[0];

        self::assertNull($row->mainKind);
        self::assertSame(["column E: unknown value 'Hotel, Restaurant & Gasthof'"], $row->problems);
    }

    public function test_the_haupt_art_among_the_weitere_arten_is_a_problem(): void
    {
        $this->write([self::row(['Haupt-Art (final)' => 'Hotel', 'Weitere Arten (max. 3)' => 'Restaurant & Gasthof, hotel'])]);

        self::assertSame(['column F: Haupt-Art among weitere Arten'], ClassificationSheet::read($this->file)->rows()[0]->problems);
    }

    public function test_more_than_three_weitere_arten_is_a_problem(): void
    {
        $this->write([
            self::row(['Weitere Arten (max. 3)' => 'Weingut, Schiff, Villa & Herrenhaus, Kloster & Kapelle']),
            self::row(['Weitere Arten (max. 3)' => 'Weingut, Schiff, Villa & Herrenhaus, Schiff']),
        ]);

        $rows = ClassificationSheet::read($this->file)->rows();

        self::assertSame(['column F: more than 3'], $rows[0]->problems);
        self::assertSame([], $rows[1]->problems);
    }

    #[DataProvider('newUrls')]
    public function test_the_new_url_gives_a_slug_only_for_a_venue_page(string $url, ?string $slug): void
    {
        $this->write([self::row(['Neue URL (final)' => $url])]);

        self::assertSame($slug, ClassificationSheet::read($this->file)->rows()[0]->newUrlSlug);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function newUrls(): iterable
    {
        yield 'venue path' => ['/location/test-hof', 'test-hof'];
        yield 'spaces and a trailing slash' => [' /location/test-hof/ ', 'test-hof'];
        yield 'absolute URL' => ['https://www.example.ch/location/test-hof', 'test-hof'];
        yield 'canton page' => ['/zuerich', null];
        yield 'empty' => ['', null];
        yield 'no slug' => ['/location/', null];
        yield 'deeper path' => ['/location/test-hof/telefon', null];
    }

    public function test_columns_are_found_by_name_and_problems_name_their_real_letter(): void
    {
        $header = ['Neue URL (final)', 'Lage', 'Haupt-Art (final)', 'Stil (Vorschlag)', 'Weitere Arten (max. 3)', 'Region alt', 'Slug (alt = neu)'];
        $this->write([['/location/test-hof', 'Am Meer', 'Weingut', 'Modern', 'Schiff', 'Thurgau', ' alt-hof ']], $header);

        $row = ClassificationSheet::read($this->file)->rows()[0];

        self::assertSame(['alt-hof', 'test-hof', 'Thurgau', VenueKind::Winery, ['ship'], ['modern']], [$row->slug, $row->newUrlSlug, $row->regionOld, $row->mainKind, $row->kinds, $row->styles]);
        self::assertSame(["column B: unknown value 'Am Meer'"], $row->problems);
    }

    public function test_a_missing_column_is_refused(): void
    {
        $this->write([], array_values(array_diff(self::HEADER, ['Lage', 'Neue URL (final)'])));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('lacks the column(s) "Lage", "Neue URL (final)"');

        ClassificationSheet::read($this->file);
    }

    public function test_an_empty_file_is_refused(): void
    {
        file_put_contents($this->file, '');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('is not the «Location-Zuordnung» sheet');

        ClassificationSheet::read($this->file);
    }

    public function test_a_missing_file_is_refused(): void
    {
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Cannot read');

        ClassificationSheet::read($this->file);
    }

    public function test_a_byte_order_mark_is_accepted(): void
    {
        $header = array_values(array_diff(self::HEADER, ['Location']));
        $this->write([\array_slice(self::row(['Slug (alt = neu)' => 'test-hof']), 1)], $header);
        file_put_contents($this->file, "\u{FEFF}".file_get_contents($this->file));

        self::assertSame('test-hof', ClassificationSheet::read($this->file)->rows()[0]->slug);
    }

    /**
     * @return array{int, string, ?string, string, ?string, list<string>, list<string>, list<string>, list<string>}
     */
    private static function flat(ClassificationRow $row): array
    {
        return [$row->line, $row->slug, $row->newUrlSlug, $row->regionOld, $row->mainKind?->value, $row->kinds, $row->settings, $row->styles, $row->problems];
    }

    /**
     * A row of the sheet with a valid Haupt-Art, built by header name.
     *
     * @param array<string, string> $cells
     *
     * @return list<string>
     */
    private static function row(array $cells): array
    {
        $cells += ['Location' => 'Test Hof', 'Slug (alt = neu)' => 'test-hof', 'Haupt-Art (final)' => 'Hotel', 'Region alt' => 'Thurgau'];

        return array_map(static fn (string $name): string => $cells[$name] ?? '', self::HEADER);
    }

    /**
     * @param list<list<string>> $rows
     * @param list<string>       $header
     */
    private function write(array $rows, array $header = self::HEADER): void
    {
        $handle = fopen($this->file, 'w');
        self::assertNotFalse($handle);
        foreach ([$header, ...$rows] as $cells) {
            fputcsv($handle, $cells, ',', '"', '', "\r\n");
        }
        fclose($handle);
    }
}
