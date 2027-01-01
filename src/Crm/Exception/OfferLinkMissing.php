<?php

declare(strict_types=1);

namespace App\Crm\Exception;

use App\Crm\ValueObject\MergeFields;
use App\Shared\Exception\DomainException;

/**
 * The text has no placeholder for the link, so the venue could not open the offer.
 */
final class OfferLinkMissing extends DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function forDeal(string $dealId): self
    {
        return new self(\sprintf('The offer mail of the deal "%s" has no %s.', $dealId, MergeFields::OFFER_LINK));
    }
}
