<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What the mail to the sales person, or to everybody on a deal without one, needs once a venue has confirmed its offer.
 */
final readonly class OfferConfirmationNotice
{
    /**
     * @param string       $company the Location's name
     * @param list<string> $emails  the staff's own addresses
     */
    public function __construct(
        public string $dealId,
        public string $company,
        public array $emails,
    ) {
    }
}
