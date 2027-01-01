<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Billing\ValueObject\InvoiceStatus;
use App\Shared\Exception\DomainException;

final class InvoiceNotInState extends DomainException
{
    public static function is(InvoiceStatus $status): self
    {
        return new self(\sprintf('An invoice in the state "%s" does not allow this.', $status->value));
    }
}
