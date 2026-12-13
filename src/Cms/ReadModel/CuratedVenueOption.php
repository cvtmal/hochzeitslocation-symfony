<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Venues\ValueObject\VenuePlace;

/**
 * A venue the curated list's (#81) "Eintrag hinzufügen" combobox offers: its id is what
 * `AddCuratedListEntry` takes; an unpublished venue is offered too and marked as such.
 */
final readonly class CuratedVenueOption
{
    public function __construct(
        public string $id,
        public int $number,
        public string $name,
        public VenuePlace $place,
        public bool $published,
    ) {
    }
}
