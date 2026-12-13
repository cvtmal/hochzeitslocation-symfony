<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * An award staff give a venue (S19, R-7). It is not bought and says nothing about the
 * package: a Gratis venue can carry one. Stored in `venues.award` (chk_venues_award), NULL
 * for a venue without one.
 */
enum Award: string implements TranslatableInterface
{
    case Empfehlung = 'empfehlung';
    case BeliebteLocation = 'beliebte_location';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('award.'.$this->value, [], 'venues', $locale);
    }
}
