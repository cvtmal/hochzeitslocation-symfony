<?php

declare(strict_types=1);

namespace App\Geo\Exception;

use App\Shared\Exception\DomainException;

/**
 * A region's rule (`regions.rule`) is not in the shape RegionRule accepts.
 */
final class InvalidRegionRule extends DomainException
{
    public static function unknownKey(string $key): self
    {
        return new self(\sprintf('The region rule has the unknown key "%s".', $key));
    }

    public static function unknownCanton(string $canton): self
    {
        return new self(\sprintf('The region rule names the unknown canton "%s".', $canton));
    }

    public static function municipality(string $value): self
    {
        return new self(\sprintf('The region rule has the invalid municipality number "%s": it must be an integer from 1 to 9999.', $value));
    }

    public static function tooMany(string $part, int $limit): self
    {
        return new self(\sprintf('The region rule has more than %d %s.', $limit, $part));
    }

    public static function circle(int $position, string $reason): self
    {
        return new self(\sprintf('Circle %d of the region rule is invalid: %s.', $position, $reason));
    }
}
