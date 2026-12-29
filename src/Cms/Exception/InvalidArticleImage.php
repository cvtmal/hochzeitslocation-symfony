<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * An uploaded article image (#24.6) cannot be stored.
 */
final class InvalidArticleImage extends DomainException
{
    public static function unreadable(?\Throwable $previous = null): self
    {
        return new self('An article image must be a readable JPEG, PNG or WebP image.', 0, $previous);
    }
}
