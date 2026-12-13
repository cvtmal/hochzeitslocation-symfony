<?php

declare(strict_types=1);

namespace App\Search\Extension;

use App\Shared\Extension\ContentBlockDefinition;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The text under the list of `/die-schoensten-hochzeitslocations` (#81, D5): how the venues were
 * chosen, the insider tips and the FAQ, as Markdown. Until staff write one, a short placeholder shows (P7).
 */
final class CuratedOutroBlock implements ContentBlockDefinition
{
    public const string KEY = 'die_schoensten.outro';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.die_schoensten_outro.label', [], 'search');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.die_schoensten_outro.placement', [], 'search');
    }

    public function maxLength(): int
    {
        return 8000;
    }

    public function fallback(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.die_schoensten_outro.placeholder', [], 'search');
    }
}
