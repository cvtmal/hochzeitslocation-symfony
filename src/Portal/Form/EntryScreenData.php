<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\VenueCardData;
use App\Cms\ReadModel\VenueEdit;

/**
 * What one screen of the entry flow asks (#97), filled from the location and turned back into the editor's cards. A
 * card starts from what is stored and takes over the screen's own fields only, so the rest of it stays as it is.
 */
interface EntryScreenData
{
    public static function fromVenue(VenueEdit $edit): static;

    /**
     * @return list<VenueCardData> in the order they are saved
     */
    public function cards(VenueEdit $edit): array;
}
