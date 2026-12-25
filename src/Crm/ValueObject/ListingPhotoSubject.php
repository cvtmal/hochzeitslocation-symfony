<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What a candidate photo shows, as `ListingPhotoJudge` names it. The first four may become a listing's
 * photo; the rest never do, whatever their quality (owner decision O-6: the photo shows the location,
 * rather none than a wrong one).
 */
enum ListingPhotoSubject: string
{
    case Exterior = 'exterior';
    case Hall = 'hall';
    case Ship = 'ship';
    case Grounds = 'grounds';
    case FoodDrink = 'food_drink';
    case People = 'people';
    case Detail = 'detail';
    case PrivateRoom = 'private_room';
    case SignOrDocument = 'sign_or_document';
    case Other = 'other';

    /** The building from outside, the hall as a whole, or the ship: good enough to stop looking. */
    public function isFirstChoice(): bool
    {
        return \in_array($this, [self::Exterior, self::Hall, self::Ship], true);
    }

    public function showsTheLocation(): bool
    {
        return $this->isFirstChoice() || self::Grounds === $this;
    }

    /** Lower is better, for two suitable photos of the same quality. */
    public function rank(): int
    {
        return match ($this) {
            self::Exterior, self::Ship => 0,
            self::Hall => 1,
            self::Grounds => 2,
            default => 9,
        };
    }
}
