<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * The invitation has no such video: removed on another device, another invitation's, or a photo.
 */
final class VideoNotFound extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('The invitation has no video "%s".', $id));
    }
}
