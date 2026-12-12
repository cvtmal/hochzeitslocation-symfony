<?php

declare(strict_types=1);

namespace App\Geo\ValueObject;

/**
 * The three parts of a region's rule; the value is the part's key in `regions.rule`.
 * The rank says which part a match counts by when several regions hold one place: the
 * lowest wins, a town list before a circle before a whole canton.
 */
enum RegionRulePart: string
{
    case TownList = 'municipalities';
    case Circle = 'circles';
    case CantonList = 'cantons';

    public function rank(): int
    {
        return match ($this) {
            self::TownList => 0,
            self::Circle => 1,
            self::CantonList => 2,
        };
    }
}
