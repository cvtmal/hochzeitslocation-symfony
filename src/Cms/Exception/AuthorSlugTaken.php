<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * Another author already has the slug (uk_authors_slug).
 */
final class AuthorSlugTaken extends DomainException
{
    public static function forSlug(string $slug): self
    {
        return new self(\sprintf('The slug "%s" belongs to another author.', $slug));
    }
}
