<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * How we address the contact person (#96). Stored in `venues.contact_salutation`
 * (chk_venues_contact_salutation); NULL means not stated. Both editors only, never on the profile.
 */
enum ContactSalutation: string implements TranslatableInterface
{
    case Ms = 'ms';
    case Mr = 'mr';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('contact_salutation.'.$this->value, [], 'venues', $locale);
    }
}
