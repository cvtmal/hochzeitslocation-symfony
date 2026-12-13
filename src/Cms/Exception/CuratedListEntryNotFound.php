<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * No entry of the curated list (#81) has this id: it was removed, or the id is made up.
 */
final class CuratedListEntryNotFound extends DomainException
{
    public static function forId(string $id): self
    {
        return new self(\sprintf('The curated list has no entry "%s".', $id));
    }
}
