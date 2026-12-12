<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Shared\Extension\ContentBlockDefinition;
use App\Shared\Extension\ContentBlockPageDefault;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * What the Gratis package holds, on its card of `/fuer-locations` (#67). Until staff write a text, the
 * template shows the catalogue's list, one key per item, which is why there is no fallback here: a
 * declared fallback is a single paragraph. `site/offer/show.html.twig` and the block editor both read
 * DEFAULT_ITEMS, so the editor's hint cannot drift from the page.
 */
final class OfferContentsFreeBlock implements ContentBlockDefinition, ContentBlockPageDefault
{
    public const string KEY = 'fuer_locations.contents_free';

    /** Keys in the `portal` catalogue. */
    public const array DEFAULT_ITEMS = [
        'offer.contents.free.default.photo',
        'offer.contents.free.default.profile',
        'offer.contents.free.default.inquiries',
        'offer.contents.free.default.pin',
        'offer.contents.free.default.similar',
        'offer.contents.free.default.rank',
    ];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.contents_free.label', [], 'portal');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.contents_free.placement', [], 'portal');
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
