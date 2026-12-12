<?php

declare(strict_types=1);

namespace App\Geo\Exception;

use App\Shared\Exception\DomainException;

/**
 * The slug is a first path segment the site already uses or keeps for itself.
 */
final class RegionSlugReserved extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('The slug "%s" is reserved.', $slug));
    }
}
