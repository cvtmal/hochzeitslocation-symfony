<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * Another landing page already has the slug (uk_landing_pages_slug).
 */
final class LandingPageSlugTaken extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('The slug "%s" belongs to another landing page.', $slug));
    }
}
