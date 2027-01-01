<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Crm\ValueObject\OfferGap;
use App\Shared\Exception\DomainException;

/**
 * The deal has no package or no price, so there is nothing to offer (S38). The dialog was open while it went away.
 */
final class DealOfferIncomplete extends DomainException
{
    /**
     * @param non-empty-list<OfferGap> $gaps
     */
    private function __construct(string $dealId, public readonly array $gaps)
    {
        parent::__construct(\sprintf('The offer of the deal "%s" lacks: %s.', $dealId, implode(', ', array_column($gaps, 'value'))));
    }

    /**
     * @param non-empty-list<OfferGap> $gaps
     */
    public static function forDeal(string $dealId, array $gaps): self
    {
        return new self($dealId, $gaps);
    }
}
