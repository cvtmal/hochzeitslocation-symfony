<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;

/**
 * A lost deal gets no offer: its link would not open (S38).
 */
final class OfferForLostDeal extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function forDeal(string $dealId): self
    {
        return new self(\sprintf('The deal "%s" is lost and gets no offer.', $dealId));
    }
}
