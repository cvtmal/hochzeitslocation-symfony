<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

/**
 * This request is wrong: the same call fails again.
 */
final class BillingRequestRefused extends DomainException
{
    /**
     * @param string|null $detail the other system's own message: the only part that staff may see
     */
    private function __construct(string $message, public readonly ?string $detail = null)
    {
        parent::__construct($message);
    }

    public static function because(string $message): self
    {
        $detail = mb_substr($message, 0, 500);

        return new self(\sprintf('The billing system refused the request: %s', $detail), $detail);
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
