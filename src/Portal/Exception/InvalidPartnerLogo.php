<?php

declare(strict_types=1);

namespace App\Portal\Exception;

use App\Shared\Exception\DomainException;

/**
 * A partner logo is a JPEG, PNG or WebP (#84). SVG and every other type are refused.
 */
final class InvalidPartnerLogo extends DomainException
{
    private function __construct(public readonly string $mime)
    {
        parent::__construct(\sprintf('A partner logo of type "%s" is not accepted.', $mime));
    }

    public static function forMime(string $mime): self
    {
        return new self($mime);
    }
}
