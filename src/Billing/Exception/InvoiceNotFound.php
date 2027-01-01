<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

final class InvoiceNotFound extends DomainException
{
    public static function forId(string $id): self
    {
        return new self(\sprintf('No invoice has the id "%s".', $id));
    }
}
