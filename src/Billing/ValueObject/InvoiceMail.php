<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

final readonly class InvoiceMail
{
    public function __construct(
        public string $to,
        public string $subject,
        public string $text,
    ) {
    }
}
