<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

/**
 * The owner must act: no call works until the configuration is right.
 */
final class BillingNotConfigured extends DomainException
{
    public static function missing(string ...$variables): self
    {
        return new self(\sprintf('Billing is not configured, set %s.', implode(', ', $variables)));
    }

    public static function tokenRefused(): self
    {
        return new self('The billing system refused the token: it is wrong or has expired.');
    }

    public static function rightMissing(): self
    {
        return new self('The token of the billing system lacks a right that this call needs.');
    }
}
