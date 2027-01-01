<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;

/**
 * A deal sells a package for the Location's Eintrag (S37), so a Location without one starts no deal.
 * Nothing was written.
 */
final class CompanyHasNoVenue extends DomainException
{
    private function __construct(public readonly string $companyId)
    {
        parent::__construct(\sprintf('Company "%s" has no venue.', $companyId));
    }

    public static function forCompany(string $companyId): self
    {
        return new self($companyId);
    }
}
