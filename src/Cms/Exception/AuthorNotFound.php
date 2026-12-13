<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * No author has the id (or the id is no UUID).
 */
final class AuthorNotFound extends DomainException
{
    public static function forId(string $id): self
    {
        return new self(\sprintf('The author "%s" does not exist.', $id));
    }
}
