<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

/**
 * One entry of the curated list (#81) as the back office's list shows it; `published` is the
 * venue's status, because an unpublished venue stays on the list but not on the page.
 */
final readonly class CuratedListAdminRow
{
    public function __construct(
        public string $id,
        public int $position,
        public int $venueNumber,
        public string $venueName,
        public bool $published,
        public string $text,
    ) {
    }
}
