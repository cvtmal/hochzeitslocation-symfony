<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * The slug's first segment is a first path segment the site already uses or keeps for itself.
 */
final class LandingPageSlugReserved extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('The slug "%s" starts with a reserved path.', $slug));
    }
}
