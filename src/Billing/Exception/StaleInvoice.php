<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

final class StaleInvoice extends DomainException
{
    public static function create(): self
    {
        return new self('Somebody else has changed this invoice in the meantime.');
    }
}
