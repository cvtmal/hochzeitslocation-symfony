<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Shared\Extension\ContentBlockDefinition;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The price line on the Premium card of `/fuer-locations` (#67). One short line, so the default is a
 * declared fallback. "zzgl. MWST" is not part of it: the page adds that itself, so an edited price
 * cannot lose it.
 */
final class OfferPricePremiumBlock implements ContentBlockDefinition
{
    public const string KEY = 'fuer_locations.price_premium';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.price_premium.label', [], 'portal');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.price_premium.placement', [], 'portal');
    }

    public function maxLength(): int
    {
        return 60;
    }

    public function fallback(): TranslatableInterface
    {
        return new TranslatableMessage('offer.price.premium.default', [], 'portal');
    }
}
