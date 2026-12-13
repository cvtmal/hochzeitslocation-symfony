<?php

declare(strict_types=1);

namespace App\Search\Extension;

use App\Shared\Extension\ContentBlockDefinition;
use App\Shared\Extension\ContentBlockPageDefault;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The text of `/ueber-uns` (#80, D8): who is behind the site, since when, how it earns its money
 * and how to reach us. Until staff write one, the template shows the catalogue's paragraphs, so
 * there is no fallback here: a declared fallback is a single paragraph. `search/guide/about.html.twig`
 * and the block editor both read DEFAULT_PARAGRAPHS, so the editor's hint cannot drift from the page.
 */
final class AboutTextBlock implements ContentBlockDefinition, ContentBlockPageDefault
{
    public const string KEY = 'ueber_uns.text';

    /** Keys in the `search` catalogue. */
    public const array DEFAULT_PARAGRAPHS = ['about.default.who', 'about.default.since', 'about.default.money', 'about.default.contact'];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.about_text.label', [], 'search');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.about_text.placement', [], 'search');
    }

    public function maxLength(): int
    {
        return 5000;
    }

    public function fallback(): ?TranslatableInterface
    {
        return null;
    }

    public function pageDefault(): array
    {
        return array_map(static fn (string $key): TranslatableInterface => new TranslatableMessage($key, [], 'search'), self::DEFAULT_PARAGRAPHS);
    }
}
