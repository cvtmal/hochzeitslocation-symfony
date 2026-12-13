<?php

declare(strict_types=1);

namespace App\Geo\Exception;

use App\Shared\Exception\DomainException;

/**
 * A region cannot be saved as given. Its rule has its own exception, InvalidRegionRule.
 * `problem()` names the refusal, so the region editor (#76) can put it on its field
 * without reading the message.
 */
final class InvalidRegion extends DomainException
{
    public const string SLUG_FORMAT = 'slug_format';
    public const string NAME = 'name';
    public const string MAIN_KEYWORD = 'main_keyword';
    public const string UNKNOWN = 'unknown';
    public const string HUB_WITH_PARENT = 'hub_with_parent';
    public const string UNKNOWN_PARENT = 'unknown_parent';
    public const string PARENT_LOOP = 'parent_loop';

    private string $problem = self::UNKNOWN;

    public static function slugFormat(string $slug): self
    {
        return self::with(self::SLUG_FORMAT, \sprintf('The slug "%s" must be lower-case letters, digits and single hyphens, at most 64 characters.', $slug));
    }

    public static function name(): self
    {
        return self::with(self::NAME, 'The name of a region must have 1 to 100 characters.');
    }

    public static function mainKeyword(): self
    {
        return self::with(self::MAIN_KEYWORD, 'The main keyword of a region must have 1 to 150 characters.');
    }

    public static function unknown(string $id): self
    {
        return self::with(self::UNKNOWN, \sprintf('Region "%s" does not exist.', $id));
    }

    public static function hubWithParent(): self
    {
        return self::with(self::HUB_WITH_PARENT, 'A hub cannot have a parent region.');
    }

    public static function unknownParent(string $parentId): self
    {
        return self::with(self::UNKNOWN_PARENT, \sprintf('The parent region "%s" does not exist.', $parentId));
    }

    public static function parentLoop(): self
    {
        return self::with(self::PARENT_LOOP, 'The parent region lies below the region itself, or its chain of parents is too long.');
    }

    /**
     * One of the constants: which rule refused the region.
     */
    public function problem(): string
    {
        return $this->problem;
    }

    private static function with(string $problem, string $message): self
    {
        $exception = new self($message);
        $exception->problem = $problem;

        return $exception;
    }
}
