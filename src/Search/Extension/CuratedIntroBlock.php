<?php

declare(strict_types=1);

namespace App\Search\Extension;

use App\Shared\Extension\ContentBlockDefinition;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The text under the h1 of `/die-schoensten-hochzeitslocations` (#81, D5). Until staff write
 * one, a short placeholder shows (P7).
 */
final class CuratedIntroBlock implements ContentBlockDefinition
{
    public const string KEY = 'die_schoensten.intro';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.die_schoensten_intro.label', [], 'search');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.die_schoensten_intro.placement', [], 'search');
    }

    public function maxLength(): int
    {
        return 1500;
    }

    public function fallback(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.die_schoensten_intro.placeholder', [], 'search');
    }
}
