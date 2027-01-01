<?php

declare(strict_types=1);

namespace App\Admin\Exception;

use App\Shared\Exception\DomainException;

final class NotificationNotFound extends DomainException
{
    public static function forId(string $id): self
    {
        return new self(\sprintf('The user has no notification with the id "%s".', $id));
    }
}
