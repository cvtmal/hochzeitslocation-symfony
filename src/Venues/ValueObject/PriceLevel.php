<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The price level the venue states for itself (S14), cheapest first.
 *
 * The value is stored in `venues.price_level` (chk_venues_price_level); NULL means unknown. With a Menü-ab price
 * the level is computed from it (#70, forMenuPrice()); without one it is the hand-set value.
 */
enum PriceLevel: string implements TranslatableInterface
{
    case Moderate = 'moderate';
    case Medium = 'medium';
    case Exclusive = 'exclusive';

    /**
     * The level of a Menü-ab price per guest (#70, FAQ: moderat < CHF 120, mittel 120–200, exklusiv > 200). CHF 120.00
     * and CHF 200.00 are medium, the cut points of `Inquiries\ValueObject\Budget`.
     */
    public static function forMenuPrice(int $rappen): self
    {
        return match (true) {
            $rappen < 12_000 => self::Moderate,
            $rappen <= 20_000 => self::Medium,
            default => self::Exclusive,
        };
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('price_level.'.$this->value, [], 'venues', $locale);
    }
}
