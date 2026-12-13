<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * No venue has the id a new curated list entry (#81) names: it was deleted, or the id is made
 * up.
 */
final class CuratedVenueNotFound extends DomainException
{
    public static function forId(string $id): self
    {
        return new self(\sprintf('No venue "%s" to add to the curated list.', $id));
    }
}
