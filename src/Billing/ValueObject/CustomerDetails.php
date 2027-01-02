<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

final readonly class CustomerDetails
{
    public function __construct(
        public string $name,
        public string $street,
        public string $postcode,
        public string $city,
        public ?string $email,
    ) {
    }
}
