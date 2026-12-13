<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What a Hochzeitspaket's price is for (#70): each guest or the whole package.
 *
 * The value is stored in `venue_wedding_packages.price_unit` (chk_venue_wedding_packages_price_unit); a price per
 * guest is capped lower than a flat one (chk_venue_wedding_packages_price).
 */
enum PriceUnit: string implements TranslatableInterface
{
    case PerGuest = 'per_guest';
    case Flat = 'flat';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('price_unit.'.$this->value, [], 'venues', $locale);
    }
}
