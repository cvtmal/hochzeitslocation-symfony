<?php

declare(strict_types=1);

namespace App\Venues;

use App\Venues\ValueObject\ClassificationRow;
use App\Venues\ValueObject\VenueKind;

/**
 * Reads the owner's «Location-Zuordnung» sheet saved as CSV (#68): Haupt-Art, weitere Arten,
 * Lage and Stil per venue. Columns are found by their header text, so added or moved columns
 * do not matter; a missing one refuses the file. The venue rows end at the first row whose
 * cells are all empty: the notes and the count table below it are ignored and only counted.
 *
 * Values are the German labels of the vocabulary (`translations/venues+intl-icu.de.yaml`),
 * compared trimmed, with runs of spaces as one, in any case; a cell holds several of them
 * separated by `,` or `;`. Nothing is guessed: an unknown value is a problem of its row.
 */
final class ClassificationSheet
{
    public const string SLUG = 'Slug (alt = neu)';
    public const string MAIN_KIND = 'Haupt-Art (final)';
    public const string KINDS = 'Weitere Arten (max. 3)';
    public const string SETTINGS = 'Lage';
    public const string STYLES = 'Stil (Vorschlag)';
    public const string REGION_OLD = 'Region alt';
    public const string NEW_URL = 'Neue URL (final)';

    private const array REQUIRED = [self::SLUG, self::MAIN_KIND, self::KINDS, self::SETTINGS, self::STYLES, self::REGION_OLD, self::NEW_URL];

    /** The most weitere Arten a venue takes (`VenueRuleViolation::tooManyKinds()`). */
    private const int MAX_KINDS = 3;

    /** Label → `VenueKind` value (also the code of the term group `kind`). */
    private const array KIND_LABELS = [
        'Hochzeitssaal & Eventlokal' => VenueKind::Hall->value,
        'Restaurant & Gasthof' => VenueKind::Restaurant->value,
        'Hotel' => VenueKind::Hotel->value,
        'Schloss & Burg' => VenueKind::Castle->value,
        'Bauernhof & Scheune' => VenueKind::FarmBarn->value,
        'Weingut' => VenueKind::Winery->value,
        'Villa & Herrenhaus' => VenueKind::Villa->value,
        'Schiff' => VenueKind::Ship->value,
        'Industrie & Loft' => VenueKind::IndustrialLoft->value,
        'Garten & Pavillon' => VenueKind::GardenPavilion->value,
        'Berghaus & Alp' => VenueKind::MountainLodge->value,
        'Kloster & Kapelle' => VenueKind::MonasteryChapel->value,
        'Besondere Location' => VenueKind::Special->value,
    ];

    /** Label → code of the term group `setting`. */
    private const array SETTING_LABELS = [
        'Am Fluss' => 'river',
        'Am See' => 'lake',
        'Auf dem Land' => 'countryside',
        'In den Bergen' => 'mountains',
        'In der Stadt' => 'city',
        'Im Wald' => 'forest',
    ];

    /** Label → code of the term group `style`. */
    private const array STYLE_LABELS = [
        'Romantisch' => 'romantic',
        'Rustikal' => 'rustic',
        'Elegant' => 'elegant',
        'Modern' => 'modern',
        'Industrial' => 'industrial',
        'Historisch' => 'historic',
        'Naturnah' => 'natural',
        'Boho' => 'boho',
        'Vintage' => 'vintage',
    ];

    /**
     * @param list<ClassificationRow> $rows
     */
    private function __construct(
        private readonly array $rows,
        private readonly ?int $blankLine,
        private readonly int $ignoredAfterBlank,
    ) {
    }

    /**
     * @throws \RuntimeException when the file cannot be read or its header lacks a column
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
            $columns = [];
            foreach (\is_array($header) ? $header : [] as $index => $name) {
                if (!\is_string($name)) {
                    continue;
                }
                $name = trim($name);
                if (!isset($columns[$name])) {
                    $columns[$name] = $index;
                }
            }
            $missing = array_values(array_diff(self::REQUIRED, array_keys($columns)));
            if ([] !== $missing) {
                throw new \RuntimeException(\sprintf('"%s" is not the «Location-Zuordnung» sheet: its first row lacks the column(s) "%s".', $path, implode('", "', $missing)));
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
                if (self::isBlank($cells)) {
                    $blankLine = $line;
                    continue;
                }
                $rows[] = self::row($line, $cells, $columns);
            }

            return new self($rows, $blankLine, $ignored);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @return list<ClassificationRow>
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

    /** How many rows follow the first all-empty row (notes, the count table); never read. */
    public function ignoredAfterBlank(): int
    {
        return $this->ignoredAfterBlank;
    }

    /**
     * @param array<int, string|null> $cells
     */
    private static function isBlank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ('' !== self::clean((string) $cell)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, string|null> $cells
     * @param array<string, int>      $columns
     */
    private static function row(int $line, array $cells, array $columns): ClassificationRow
    {
        $cell = static fn (string $name): string => trim((string) ($cells[$columns[$name]] ?? ''));
        $letter = static fn (string $name): string => self::letter($columns[$name]);
        $problems = [];

        $mainKind = null;
        $mainLabel = self::clean($cell(self::MAIN_KIND));
        if ('' === $mainLabel) {
            $problems[] = \sprintf('column %s: Haupt-Art missing', $letter(self::MAIN_KIND));
        } else {
            $code = self::lookup(self::KIND_LABELS, $mainLabel);
            if (null === $code) {
                $problems[] = \sprintf("column %s: unknown value '%s'", $letter(self::MAIN_KIND), $mainLabel);
            } else {
                $mainKind = VenueKind::from($code);
            }
        }

        $kinds = self::codes(self::KIND_LABELS, $cell(self::KINDS), $letter(self::KINDS), $problems);
        if (\count($kinds) > self::MAX_KINDS) {
            $problems[] = \sprintf('column %s: more than %d', $letter(self::KINDS), self::MAX_KINDS);
        }
        if (null !== $mainKind && \in_array($mainKind->value, $kinds, true)) {
            $problems[] = \sprintf('column %s: Haupt-Art among weitere Arten', $letter(self::KINDS));
        }
        $settings = self::codes(self::SETTING_LABELS, $cell(self::SETTINGS), $letter(self::SETTINGS), $problems);
        $styles = self::codes(self::STYLE_LABELS, $cell(self::STYLES), $letter(self::STYLES), $problems);

        return new ClassificationRow(
            line: $line,
            slug: $cell(self::SLUG),
            newUrlSlug: self::newUrlSlug($cell(self::NEW_URL)),
            regionOld: $cell(self::REGION_OLD),
            mainKind: $mainKind,
            kinds: $kinds,
            settings: $settings,
            styles: $styles,
            problems: $problems,
        );
    }

    /**
     * The codes of a cell's labels in sheet order, each once; an unknown label is added to `$problems`.
     *
     * @param array<string, string> $labels
     * @param list<string>          $problems
     *
     * @return list<string>
     */
    private static function codes(array $labels, string $cell, string $letter, array &$problems): array
    {
        $codes = [];
        foreach (preg_split('/[,;]/', $cell) ?: [] as $part) {
            $label = self::clean($part);
            if ('' === $label) {
                continue;
            }
            $code = self::lookup($labels, $label);
            if (null === $code) {
                $problems[] = \sprintf("column %s: unknown value '%s'", $letter, $label);
            } elseif (!\in_array($code, $codes, true)) {
                $codes[] = $code;
            }
        }

        return $codes;
    }

    /**
     * @param array<string, string> $labels
     */
    private static function lookup(array $labels, string $label): ?string
    {
        $wanted = mb_strtolower($label);
        foreach ($labels as $known => $code) {
            if (mb_strtolower($known) === $wanted) {
                return $code;
            }
        }

        return null;
    }

    /** Trimmed, with every run of white space (a no-break space too) as one space. */
    private static function clean(string $value): string
    {
        // Invalid UTF-8 fails the pattern: keep the value, so it is reported as unknown, not dropped.
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /** The slug of a venue page path `/location/<slug>` (an absolute URL too), else null. */
    private static function newUrlSlug(string $url): ?string
    {
        return 1 === preg_match('~\A(?:https?://[^/]+)?/location/([^/?#\s]+)/?\z~', $url, $match) ? $match[1] : null;
    }

    /** The spreadsheet letter of a 0-based column index: 0 → A, 25 → Z, 26 → AA. */
    private static function letter(int $index): string
    {
        $letter = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $letter = \chr(65 + ($n - 1) % 26).$letter;
        }

        return $letter;
    }
}
