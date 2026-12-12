<?php

declare(strict_types=1);

namespace App\Geo\Exception;

use App\Shared\Exception\DomainException;

/**
 * Another region already has the slug.
 */
final class RegionSlugTaken extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('Another region already has the slug "%s".', $slug));
    }
}
