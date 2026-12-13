<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Who caters a wedding at the venue («Ausstattung» row 39, #83). Stored in the nullable
 * `venues.catering` (chk_venues_catering, cases in its order); NULL means unknown. It replaced
 * the FAQ answer `own_catering` and the amenity ticks own_kitchen, catering_available and
 * external_caterers; the listing's «Externe Caterer erlaubt» matches allowsOwnCaterer().
 */
enum Catering: string implements TranslatableInterface
{
    case InHouse = 'in_house';
    case InHouseOrOwn = 'in_house_or_own';
    case OwnOnly = 'own_only';
    case FixedPartner = 'fixed_partner';

    /**
     * Whether the couple may bring their own caterer.
     */
    public function allowsOwnCaterer(): bool
    {
        return self::InHouseOrOwn === $this || self::OwnOnly === $this;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('catering.'.$this->value, [], 'venues', $locale);
    }
}
