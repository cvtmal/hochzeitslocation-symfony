<?php

declare(strict_types=1);

namespace App\Venues\ValueObject;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The trade of a venue's Partner-Dienstleister (#70, «Ausstattung» area 13; «Mobiliar» since #90).
 *
 * The value is stored in `venue_partners.category` (chk_venue_partners_category).
 */
enum PartnerCategory: string implements TranslatableInterface
{
    case FlowersDecor = 'flowers_decor';
    case Photography = 'photography';
    case Videography = 'videography';
    case Officiant = 'officiant';
    case Dj = 'dj';
    case Musicians = 'musicians';
    case WeddingPlanner = 'wedding_planner';
    case Furniture = 'furniture';

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        return $translator->trans('partner_category.'.$this->value, [], 'venues', $locale);
    }
}
