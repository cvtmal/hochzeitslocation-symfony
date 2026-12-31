<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

use Symfony\Component\Translation\TranslatableMessage;

/**
 * A flash of the invitation screens, in the module's own catalogue (as `CmsFlash`).
 */
final readonly class ContributionsFlash
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public static function message(string $key, array $parameters = []): TranslatableMessage
    {
        return new TranslatableMessage($key, $parameters, 'contributions');
    }
}
