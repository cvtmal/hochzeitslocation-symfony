<?php

declare(strict_types=1);

namespace App\Contributions\Exception;

use App\Shared\Exception\DomainException;

/**
 * The invitation has no such file for staff to delete: another invitation's, already deleted, not fully uploaded, or
 * the questionnaire is not sent yet.
 */
final class FileNotDeletable extends DomainException
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('The file "%s" cannot be deleted.', $id));
    }
}
