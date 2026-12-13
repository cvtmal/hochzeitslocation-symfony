<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * Another guide already has the slug (uk_guides_slug).
 */
final class GuideSlugTaken extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('The slug "%s" belongs to another guide.', $slug));
    }
}
