<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\ReadModel\VenueEdit;

/**
 * The Fotos screen (#101) asks nothing itself: the island and the upload form save each photo at once.
 */
final class EntryPhotosData implements EntryScreenData
{
    public static function fromVenue(VenueEdit $edit): static
    {
        return new self();
    }

    public function cards(VenueEdit $edit): array
    {
        return [];
    }
}
