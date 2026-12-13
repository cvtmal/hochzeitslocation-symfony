<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;
use App\Venues\ValueObject\Package;

/**
 * A deal sells a paid package only (#65, D6): Gratis is no sale. The forms and the inline edit offer Standard and
 * Premium only; this is the handlers' own guard, backed by chk_crm_deals_package. The API answers 422 on `value`.
 */
final class PackageNotForSale extends DomainException
{
    private function __construct(public readonly Package $package)
    {
        parent::__construct(\sprintf('A deal cannot sell the package "%s".', $package->value));
    }

    public static function forPackage(Package $package): self
    {
        return new self($package);
    }
}
