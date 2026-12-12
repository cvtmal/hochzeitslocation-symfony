<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Shared\Extension\ContentBlockDefinition;
use App\Shared\Extension\ContentBlockPageDefault;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * What the Standard package holds, on its card of `/fuer-locations` (#67). Until staff write a text, the
 * template shows the catalogue's list, one key per item, which is why there is no fallback here: a
 * declared fallback is a single paragraph. `site/offer/show.html.twig` and the block editor both read
 * DEFAULT_ITEMS, so the editor's hint cannot drift from the page.
 */
final class OfferContentsStandardBlock implements ContentBlockDefinition, ContentBlockPageDefault
{
    public const string KEY = 'fuer_locations.contents_standard';

    /** Keys in the `portal` catalogue. */
    public const array DEFAULT_ITEMS = [
        'offer.contents.standard.default.photos',
        'offer.contents.standard.default.contact',
        'offer.contents.standard.default.rooms',
        'offer.contents.standard.default.prices',
        'offer.contents.standard.default.wedding_package',
        'offer.contents.standard.default.google_rating',
        'offer.contents.standard.default.no_similar',
        'offer.contents.standard.default.rank',
        'offer.contents.standard.default.statistics',
        'offer.contents.standard.default.multi_inquiries',
        'offer.contents.standard.default.guides',
        'offer.contents.standard.default.special_offer',
    ];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.contents_standard.label', [], 'portal');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.contents_standard.placement', [], 'portal');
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
