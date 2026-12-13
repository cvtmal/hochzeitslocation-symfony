<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * The entry's `updated_at` moved on after its text was read (#81): someone else saved it in
 * between, and saving now would overwrite that change.
 */
final class CuratedListEntryStale extends DomainException
{
    public static function forId(string $id): self
    {
        return new self(\sprintf('The curated list entry "%s" was changed after it was loaded.', $id));
    }
}
