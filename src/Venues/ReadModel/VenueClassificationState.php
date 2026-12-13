<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

/**
 * What the classification import (#68, `app:venues:import-classification`) needs of one venue to
 * build its `ChangeVenueTerms` and to tell an unchanged row from a changed one.
 *
 * - `loadedAt` is `venues.updated_at` in Unix seconds, read from the database as the CMS editor
 *   reads it (`VenueEditing::open()` compares it).
 * - `terms` has a key for each of the eight groups of `ChangeVenueTermsHandler::GROUPS`, codes
 *   sorted, `[]` when none: the command empties a group it is not given, so all eight are passed.
 * - `main` holds the main code of each of those groups, null when the group has none.
 * - `inLakeRegion`: one of the venue's `venue_regions` is a region with `is_lake` (#68, D1).
 * - `slug` is the current `de` slug, `''` without a `de` translation.
 */
final readonly class VenueClassificationState
{
    /**
     * @param array<string, list<string>> $terms TermGroup value → codes, sorted
     * @param array<string, string|null>  $main  TermGroup value → main code
     */
    public function __construct(
        public int $number,
        public string $slug,
        public string $loadedAt,
        public bool $published,
        public ?string $mainKind,
        public bool $aperoLocation,
        public array $terms,
        public array $main,
        public bool $inLakeRegion,
        public bool $hasTown,
    ) {
    }
}
