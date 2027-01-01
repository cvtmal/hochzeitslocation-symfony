<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

final readonly class CustomerDetails
{
    /**
     * @param string|null $email null leaves the address that the billing system has
     */
    public function __construct(
        public string $name,
        public string $street,
        public string $postcode,
        public string $city,
        public ?string $email,
    ) {
    }
}
