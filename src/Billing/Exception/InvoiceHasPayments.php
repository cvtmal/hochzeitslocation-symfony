<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

final class InvoiceHasPayments extends DomainException
{
    public static function create(): self
    {
        return new self('An invoice with a payment cannot be cancelled.');
    }
}
