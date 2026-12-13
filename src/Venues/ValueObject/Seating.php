<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The seating types a room states capacities for (DP-8, «Ausstattung» row 20): banquet as a
 * min/max pair (`capacity_banquet_min`, `_max`), apéro as a maximum only (`capacity_apero_max`;
 * seatingMin() is always null for it). Seminar and concert were struck in #83.
 */
enum Seating: string implements TranslatableInterface
{
    case Banquet = 'banquet';
    case Apero = 'apero';

    /**
     * Whether the type has a minimum column; apéro has a maximum only.
     */
    public function hasMinimum(): bool
    {
        return self::Banquet === $this;
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('seating.'.$this->value, [], 'venues', $locale);
    }
}
