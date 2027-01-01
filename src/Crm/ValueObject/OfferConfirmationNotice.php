<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * What the mail to the sales person needs once a venue has confirmed its offer.
 */
final readonly class OfferConfirmationNotice
{
    /**
     * @param string $company the Location's name
     * @param string $email   the sales person's own address
     */
    public function __construct(
        public string $dealId,
        public string $company,
        public string $email,
    ) {
    }
}
