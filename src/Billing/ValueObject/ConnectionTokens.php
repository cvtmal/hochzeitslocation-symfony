<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * What the billing system hands out for a connection. Neither token is ever shown or logged.
 */
final readonly class ConnectionTokens
{
    public function __construct(
        #[\SensitiveParameter]
        public string $accessToken,
        public \DateTimeImmutable $expiresAt,
        #[\SensitiveParameter]
        public string $refreshToken,
    ) {
    }
}
