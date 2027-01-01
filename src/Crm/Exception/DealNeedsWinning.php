<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;

/**
 * A deal is won with its package and price (S39), so a plain move to `won` is refused: `WinDeal` does it. Nothing was
 * written.
 */
final class DealNeedsWinning extends DomainException
{
    private function __construct(public readonly string $dealId)
    {
        parent::__construct(\sprintf('Deal "%s" is won with a package and a price, not by a move.', $dealId));
    }

    public static function forDeal(string $dealId): self
    {
        return new self($dealId);
    }
}
