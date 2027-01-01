<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Shared\Exception\DomainException;

/**
 * The offer cannot be confirmed: it is gone, replaced or expired, or its deal is lost (S38). The venue sees one page for
 * all four. The message names the id and never the token, which would open the offer.
 */
final class OfferNotValid extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function forOffer(string $offerId): self
    {
        return new self(\sprintf('The offer "%s" can no longer be confirmed.', $offerId));
    }
}
