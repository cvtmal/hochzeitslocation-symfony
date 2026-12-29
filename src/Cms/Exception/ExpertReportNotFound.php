<?php

declare(strict_types=1);

namespace App\Cms\Exception;

use App\Shared\Exception\DomainException;

/**
 * No Erfahrungsbericht has the id (or the id is no UUID).
 */
final class ExpertReportNotFound extends DomainException
{
    public static function forId(string $id): self
    {
        return new self(\sprintf('The expert report "%s" does not exist.', $id));
    }
}
