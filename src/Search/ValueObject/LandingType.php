<?php

declare(strict_types=1);

namespace App\Search\ValueObject;

/**
 * The kinds of listing landing page (#17): `/hochzeitslocations/{canton}`,
 * `/hochzeitslocations/{canton}/{town}` and `/hochzeitslocations/{kind}` (a VenueKind, #59).
 */
enum LandingType: string
{
    case Canton = 'canton';
    case Town = 'town';
    case Kind = 'kind';
}
