<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

/**
 * The billing system gave no usable answer: try again later. A write may have happened all the same.
 */
final class BillingUnavailable extends DomainException
{
    public static function because(string $reason, ?\Throwable $previous = null): self
    {
        return new self(\sprintf('The billing system is not available: %s', $reason), previous: $previous);
    }
}
