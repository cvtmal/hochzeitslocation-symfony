<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * A reorder of the curated list (#81) named other entries than the list holds: an entry was
 * added or removed after the page was loaded, so the order sent is of an older list.
 */
final class CuratedListStale extends DomainException
{
    public static function forReorder(): self
    {
        return new self('The curated list changed after it was loaded.');
    }
}
