<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One entry of the curated list (#81) as its editor loads it, with `loadedAt`, the stale token
 * (`updated_at` in Unix seconds) that `SaveCuratedListEntry` takes back.
 */
final readonly class CuratedListEntryEdit
{
    public function __construct(
        public string $id,
        public int $venueNumber,
        public string $venueName,
        public string $text,
        public string $loadedAt,
    ) {
    }
}
