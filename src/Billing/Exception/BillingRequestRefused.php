<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

/**
 * This request is wrong: the same call fails again.
 */
final class BillingRequestRefused extends DomainException
{
    public static function because(string $message): self
    {
        return new self(\sprintf('The billing system refused the request: %s', mb_substr($message, 0, 200)));
    }

    public static function notFound(): self
    {
        return new self('This record is not in the billing system any more.');
    }

    public static function unknownReference(string $reference): self
    {
        return new self(\sprintf('"%s" is not a reference of this billing system.', $reference));
    }
}
