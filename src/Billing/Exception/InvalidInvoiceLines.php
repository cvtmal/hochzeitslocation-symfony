<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Billing\ValueObject\InvoiceLineInput;
use App\Shared\Exception\DomainException;

final class InvalidInvoiceLines extends DomainException
{
    public static function count(int $count): self
    {
        return new self(\sprintf('An invoice has 1 to %d lines, not %d.', InvoiceLineInput::MAX_PER_INVOICE, $count));
    }
}
