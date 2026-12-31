<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * The secret of an invitation link: 32 random bytes as base64url. Stored in clear, so that staff can copy the
 * link again (S30).
 */
final readonly class InvitationToken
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
