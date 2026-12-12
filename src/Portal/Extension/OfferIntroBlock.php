<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Shared\Extension\ContentBlockDefinition;
use App\Shared\Extension\ContentBlockPageDefault;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The text under the h1 of `/fuer-locations` (#67). Until staff write one, the template shows the
 * catalogue's default. It is declared as a page default like the page's other long blocks, so
 * `site/offer/show.html.twig` and the block editor both read DEFAULT_PARAGRAPHS and the editor's
 * hint cannot drift from the page.
 */
final class OfferIntroBlock implements ContentBlockDefinition, ContentBlockPageDefault
{
    public const string KEY = 'fuer_locations.intro';

    /** Keys in the `portal` catalogue. */
    public const array DEFAULT_PARAGRAPHS = [
        'offer.intro.default',
    ];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.intro.label', [], 'portal');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.intro.placement', [], 'portal');
    }

    public function maxLength(): int
    {
        return 600;
    }

    public function fallback(): ?TranslatableInterface
    {
        return null;
    }

    public function pageDefault(): array
    {
        return array_map(static fn (string $key): TranslatableInterface => new TranslatableMessage($key, [], 'portal'), self::DEFAULT_PARAGRAPHS);
    }
}
