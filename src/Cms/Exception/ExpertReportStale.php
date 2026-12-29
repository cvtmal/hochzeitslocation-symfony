<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * The report's `updated_at` moved on after it was loaded: someone else saved it in between, and
 * saving now would overwrite that change.
 */
final class ExpertReportStale extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('The expert report "%s" was changed after it was loaded.', $slug));
    }
}
