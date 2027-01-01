<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

/**
 * The billing system comes to another total, so a setting there is wrong, most likely the VAT rate.
 */
final class InvoiceTotalDiffers extends DomainException
{
    private function __construct(public readonly int $ourRappen, public readonly int $theirRappen)
    {
        parent::__construct(\sprintf('The billing system comes to %d Rappen instead of %d.', $theirRappen, $ourRappen));
    }

    public static function between(int $ourRappen, int $theirRappen): self
    {
        return new self($ourRappen, $theirRappen);
    }
}
