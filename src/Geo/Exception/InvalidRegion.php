<?php

declare(strict_types=1);

namespace App\Geo\Exception;

use App\Shared\Exception\DomainException;

/**
 * A region cannot be saved as given. Its rule has its own exception, InvalidRegionRule.
 */
final class InvalidRegion extends DomainException
{
    public static function slugFormat(string $slug): self
    {
        return new self(\sprintf('The slug "%s" must be lower-case letters, digits and single hyphens, at most 80 characters.', $slug));
    }

    public static function name(): self
    {
        return new self('The name of a region must have 1 to 100 characters.');
    }

    public static function mainKeyword(): self
    {
        return new self('The main keyword of a region must have 1 to 150 characters.');
    }

    public static function unknown(string $id): self
    {
        return new self(\sprintf('Region "%s" does not exist.', $id));
    }

    public static function hubWithParent(): self
    {
        return new self('A hub cannot have a parent region.');
    }

    public static function unknownParent(string $parentId): self
    {
        return new self(\sprintf('The parent region "%s" does not exist.', $parentId));
    }

    public static function parentLoop(): self
    {
        return new self('The parent region lies below the region itself, or its chain of parents is too long.');
    }
}
