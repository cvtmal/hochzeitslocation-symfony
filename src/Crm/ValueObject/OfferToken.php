<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * The secret of an offer's link: 32 random bytes as base64url, stored in clear as an invitation's is (S38).
 */
final readonly class OfferToken
{
    private function __construct()
    {
    }

    public static function generate(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function isValid(string $token): bool
    {
        return 1 === preg_match('/\A[A-Za-z0-9_-]{43}\z/', $token);
    }
}
