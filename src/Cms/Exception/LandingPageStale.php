<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * The page's `updated_at` moved on after its texts were read (#75): someone else saved it in
 * between, and saving now would overwrite that change.
 */
final class LandingPageStale extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('The landing page "%s" was changed after it was loaded.', $slug));
    }
}
