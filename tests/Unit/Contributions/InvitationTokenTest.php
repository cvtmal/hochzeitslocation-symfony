<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contributions;

use App\Contributions\ValueObject\InvitationToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvitationTokenTest extends TestCase
{
    public function test_generates_43_url_safe_characters_that_differ(): void
    {
        $token = InvitationToken::generate();

        self::assertSame(43, \strlen($token));
        self::assertTrue(InvitationToken::isValid($token));
        self::assertNotSame($token, InvitationToken::generate());
    }

    #[DataProvider('malformed')]
    public function test_refuses_a_malformed_token(string $token): void
    {
        self::assertFalse(InvitationToken::isValid($token));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'empty' => [''];
        yield '42 characters' => [str_repeat('a', 42)];
        yield '44 characters' => [str_repeat('a', 44)];
        yield 'plus' => [str_repeat('a', 42).'+'];
        yield 'trailing newline' => [str_repeat('a', 43)."\n"];
    }
}
