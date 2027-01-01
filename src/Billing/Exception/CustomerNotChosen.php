<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

final class CustomerNotChosen extends DomainException
{
    public static function create(): self
    {
        return new self('The Location has no customer in the billing system yet, and none was chosen.');
    }
}
