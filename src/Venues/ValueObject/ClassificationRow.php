<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

/**
 * One venue row of the «Location-Zuordnung» sheet (#68), as `ClassificationSheet` read it.
 *
 * `line` is the sheet's row number (the header is row 1; a cell with a line break does not
 * add one). `slug` is column B trimmed, `newUrlSlug` the segment after `/location/` of
 * column O (null when O is empty or names no venue page, such as `/zuerich`). `kinds`,
 * `settings` and `styles` are term codes in sheet order without duplicates. A row with a
 * problem is never applied, not even in part; each problem names the column letter.
 */
final readonly class ClassificationRow
{
    /**
     * @param list<string> $kinds    weitere Arten (codes of the group `kind`)
     * @param list<string> $settings codes of the group `setting`
     * @param list<string> $styles   codes of the group `style`
     * @param list<string> $problems e.g. "column G: unknown value 'Am Meer'"
     */
    public function __construct(
        public int $line,
        public string $slug,
        public ?string $newUrlSlug,
        public string $regionOld,
        public ?VenueKind $mainKind,
        public array $kinds,
        public array $settings,
        public array $styles,
        public array $problems,
    ) {
    }

    public function hasProblems(): bool
    {
        return [] !== $this->problems;
    }
}
