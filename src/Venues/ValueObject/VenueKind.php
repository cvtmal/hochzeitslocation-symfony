<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The thirteen kinds of venue (S18), in the order of the vocabulary.
 *
 * A venue has one Haupt-Art, stored in `venues.main_kind` (chk_venues_main_kind), and up to
 * three weitere Arten as terms of the group `kind` (TermGroup::Kind), whose codes are these
 * same values. That is why the label is the term's: `term.kind.<value>` in the `venues`
 * catalogue serves the select, the chips, the card and the filter alike.
 */
enum VenueKind: string implements TranslatableInterface
{
    case Hall = 'hall';
    case Restaurant = 'restaurant';
    case Hotel = 'hotel';
    case Castle = 'castle';
    case FarmBarn = 'farm_barn';
    case Winery = 'winery';
    case Villa = 'villa';
    case Ship = 'ship';
    case IndustrialLoft = 'industrial_loft';
    case GardenPavilion = 'garden_pavilion';
    case MountainLodge = 'mountain_lodge';
    case MonasteryChapel = 'monastery_chapel';
    case Special = 'special';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('term.kind.'.$this->value, [], 'venues', $locale);
    }
}
