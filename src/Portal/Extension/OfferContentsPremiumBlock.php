<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Shared\Extension\ContentBlockDefinition;
use App\Shared\Extension\ContentBlockPageDefault;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * What the Premium package holds, on its card of `/fuer-locations` (#67). Until staff write a text, the
 * template shows the catalogue's list, one key per item, which is why there is no fallback here: a
 * declared fallback is a single paragraph. `site/offer/show.html.twig` and the block editor both read
 * DEFAULT_ITEMS, so the editor's hint cannot drift from the page.
 */
final class OfferContentsPremiumBlock implements ContentBlockDefinition, ContentBlockPageDefault
{
    public const string KEY = 'fuer_locations.contents_premium';

    /** Keys in the `portal` catalogue. */
    public const array DEFAULT_ITEMS = [
        'offer.contents.premium.default.standard',
        'offer.contents.premium.default.photos',
        'offer.contents.premium.default.rooms',
        'offer.contents.premium.default.wedding_packages',
        'offer.contents.premium.default.rank',
        'offer.contents.premium.default.pin',
        'offer.contents.premium.default.report',
        'offer.contents.premium.default.multi_inquiries',
        'offer.contents.premium.default.best_of',
        'offer.contents.premium.default.blog_post',
        'offer.contents.premium.default.spotlight',
        'offer.contents.premium.default.instagram',
    ];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.contents_premium.label', [], 'portal');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.contents_premium.placement', [], 'portal');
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
        return array_map(static fn (string $key): TranslatableInterface => new TranslatableMessage($key, [], 'portal'), self::DEFAULT_ITEMS);
    }
}
