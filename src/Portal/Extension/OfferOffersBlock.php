<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Portal\ValueObject\PackagePrice;
use App\Shared\Extension\ContentBlockDefinition;
use App\Shared\Extension\ContentBlockPageDefault;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The extras and discounts under the three cards of `/fuer-locations` (#67). Until staff write a text, the
 * template shows the catalogue's list, one key per item, which is why there is no fallback here: a
 * declared fallback is a single paragraph. `site/offer/show.html.twig` and the block editor both read
 * DEFAULT_ITEMS, so the editor's hint cannot drift from the page.
 */
final class OfferOffersBlock implements ContentBlockDefinition, ContentBlockPageDefault
{
    public const string KEY = 'fuer_locations.offers';

    /** The page leaves this line out once the offer is over. */
    public const string FOUNDING_ITEM = 'offer.offers.default.founding';

    /** Keys in the `portal` catalogue. */
    public const array DEFAULT_ITEMS = [
        'offer.offers.default.blog_post',
        self::FOUNDING_ITEM,
        'offer.offers.default.trial',
        'offer.offers.default.prepay',
    ];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.offers.label', [], 'portal');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.offers.placement', [], 'portal');
    }

    public function maxLength(): int
    {
        return 1500;
    }

    public function fallback(): ?TranslatableInterface
    {
        return null;
    }

    public function pageDefault(): array
    {
        return array_map(static fn (string $key): TranslatableInterface => new TranslatableMessage($key, ['until' => PackagePrice::foundingLastDay()], 'portal'), self::DEFAULT_ITEMS);
    }
}
