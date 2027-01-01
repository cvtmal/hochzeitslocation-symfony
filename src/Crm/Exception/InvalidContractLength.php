<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Crm\ValueObject\ContractPeriod;
use App\Shared\Exception\DomainException;

/**
 * A term of no month or of more than five years (S39), refused ahead of the form's own range.
 */
final class InvalidContractLength extends DomainException
{
    private function __construct(public readonly int $months)
    {
        parent::__construct(\sprintf('A contract runs %d to %d months, not %d.', ContractPeriod::MIN_MONTHS, ContractPeriod::MAX_MONTHS, $months));
    }

    public static function ofMonths(int $months): self
    {
        return new self($months);
    }
}
