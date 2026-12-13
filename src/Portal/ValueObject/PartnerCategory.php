<?php

declare(strict_types=1);

namespace App\Portal\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * What a partner on /partner is (#84): a location, or one of the services around a wedding.
 * A location also names its kind (`partner_submissions.venue_kind`); a service never does.
 */
enum PartnerCategory: string implements TranslatableInterface
{
    case Location = 'location';
    case Fotograf = 'fotograf';
    case Floristik = 'floristik';
    case DjMusik = 'dj_musik';
    case Catering = 'catering';
    case Planung = 'planung';
    case Trauredner = 'trauredner';
    case ModeBeauty = 'mode_beauty';
    case Sonstiges = 'sonstiges';

    /**
     * Every category but the location, in the order of the cases.
     *
     * @return list<self>
     */
    public static function services(): array
    {
        return array_values(array_filter(self::cases(), static fn (self $category): bool => self::Location !== $category));
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('partner.category.'.$this->value, [], 'portal', $locale);
    }
}
