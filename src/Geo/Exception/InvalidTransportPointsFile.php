<?php

declare(strict_types=1);

namespace App\Geo\Exception;

use App\Shared\Exception\DomainException;

/**
 * The transport points CSV cannot be read or has not the header `kind,ref,name,lat,lng`.
 * A bad row is not an error: the import counts it as invalid and goes on.
 */
final class InvalidTransportPointsFile extends DomainException
{
    public static function unreadable(string $path): self
    {
        return new self(\sprintf('The transport points file "%s" cannot be read.', $path));
    }

    public static function unexpectedHeader(string $path, string $header): self
    {
        return new self(\sprintf('The transport points file "%s" has an unexpected header "%s".', $path, $header));
    }
}
