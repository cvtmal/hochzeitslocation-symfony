<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;

/**
 * The deal does not wait for its activation (S39): not won, no venue, no package, the venue no longer the company's, the
 * venue has bought the deal's package already, or the contract has an end. It was activated, or changed, while the form
 * was open.
 */
final class DealNotWaiting extends DomainException
{
    private function __construct(public readonly string $dealId)
    {
        parent::__construct(\sprintf('Deal "%s" does not wait for its activation.', $dealId));
    }

    public static function forDeal(string $dealId): self
    {
        return new self($dealId);
    }
}
