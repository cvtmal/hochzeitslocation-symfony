<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * The reference is opaque: only the billing system that gave it can read it.
 */
final readonly class Customer
{
    public function __construct(
        public string $reference,
        public string $name,
        public ?string $email,
        public ?string $street,
        public ?string $postcode,
        public ?string $city,
    ) {
    }
}
