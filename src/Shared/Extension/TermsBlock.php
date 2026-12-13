<?php

declare(strict_types=1);

namespace App\Shared\Extension;

use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The whole text of `/agb` (#81, R-27). Until staff write it, a short placeholder shows (P7).
 */
final class TermsBlock implements ContentBlockDefinition
{
    public const string KEY = 'legal.terms';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.legal_terms.label', [], 'shared');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('blocks.legal_terms.placement', [], 'shared');
    }

    public function maxLength(): int
    {
        return 30000;
    }

    public function fallback(): TranslatableInterface
    {
        return new TranslatableMessage('legal.terms.placeholder', [], 'shared');
    }
}
