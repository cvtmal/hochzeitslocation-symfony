<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Adapter\Bexio\BexioConfig;
use App\Billing\Adapter\Bexio\BexioTokenEndpoint;
use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ReadModel\BillingSettingsRow;
use App\Billing\ValueObject\AccountIds;
use App\Billing\ValueObject\ConnectionTokens;
use App\Shared\Exception\DomainException;
use App\Tests\Support\Billing\FakeBexio;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The token endpoint of Bexio's login, and which token a request gets. Renewing is BexioTokenRenewalTest's.
 */
final class BexioConnectionTest extends TestCase
{
    private const string NOW = '2027-01-04 10:00:00';
    private const string SECRET = 'secret-test-token';

    public function test_a_code_becomes_tokens(): void
    {
        $response = FakeBexio::tokens();

        $tokens = self::endpoint($response)->exchange(self::settings(), 'the-code', 'https://site.test/bexio/verbunden', 'the-verifier');

        self::assertEquals(new ConnectionTokens('new-access', new \DateTimeImmutable('2027-01-04 11:00:00'), 'new-refresh'), $tokens);
        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame(FakeBexio::TOKEN_URL, $response->getRequestUrl());
        self::assertSame([
            'grant_type' => 'authorization_code',
            'code' => 'the-code',
            'redirect_uri' => 'https://site.test/bexio/verbunden',
            'code_verifier' => 'the-verifier',
            'client_id' => 'client',
            'client_secret' => self::SECRET,
        ], self::body($response));
    }

    public function test_a_refresh_takes_the_new_refresh_token(): void
    {
        $response = FakeBexio::tokens();

        $tokens = self::endpoint($response)->refresh(self::settings(), 'old-refresh');

        self::assertSame('new-refresh', $tokens->refreshToken);
        self::assertSame(['grant_type' => 'refresh_token', 'refresh_token' => 'old-refresh', 'client_id' => 'client', 'client_secret' => self::SECRET], self::body($response));
    }

    public function test_a_refresh_without_a_new_refresh_token_keeps_the_old_one(): void
    {
        self::assertSame('old-refresh', self::endpoint(FakeBexio::tokens(['refresh_token' => null]))->refresh(self::settings(), 'old-refresh')->refreshToken);
    }

    public function test_without_a_lifetime_the_access_token_is_short_lived(): void
    {
        $tokens = self::endpoint(FakeBexio::tokens(['expires_in' => null]))->refresh(self::settings(), 'old-refresh');

        self::assertEquals(new \DateTimeImmutable('2027-01-04 10:05:00'), $tokens->expiresAt);
    }

    /**
     * @param class-string<DomainException> $onExchange
     * @param class-string<DomainException> $onRefresh
     */
    #[DataProvider('failures')]
    public function test_a_failure_names_no_secret(MockResponse $response, string $onExchange, string $onRefresh, string $message): void
    {
        $calls = [
            $onExchange => static fn () => self::endpoint(clone $response)->exchange(self::settings(), self::SECRET, 'https://site.test/', self::SECRET),
            $onRefresh.' ' => static fn () => self::endpoint(clone $response)->refresh(self::settings(), self::SECRET),
        ];

        foreach ($calls as $expected => $call) {
            try {
                $call();
                self::fail('Nothing was thrown.');
            } catch (DomainException $failure) {
                self::assertSame(trim($expected), $failure::class);
                self::assertStringNotContainsString(self::SECRET, (string) $failure);
            }
        }
        self::assertStringContainsString($message, $failure->getMessage());
    }

    /**
     * @return iterable<string, array{MockResponse, class-string<DomainException>, class-string<DomainException>, string}>
     */
    public static function failures(): iterable
    {
        yield 'code or refresh token is over' => [FakeBexio::loginError('invalid_grant'), BillingRequestRefused::class, BillingNotConfigured::class, 'connection to the billing system has ended'];
        yield 'wrong secret' => [FakeBexio::loginError('unauthorized_client', 401), BillingNotConfigured::class, BillingNotConfigured::class, 'refused the client id'];
        yield 'unknown client' => [FakeBexio::loginError('invalid_client', 401), BillingNotConfigured::class, BillingNotConfigured::class, 'refused the client id'];
        yield 'too many requests' => [FakeBexio::loginError('slow_down', 429), BillingUnavailable::class, BillingUnavailable::class, 'HTTP 429'];
        yield 'down' => [new MockResponse('<html>', ['http_code' => 503]), BillingUnavailable::class, BillingUnavailable::class, 'HTTP 503'];
        yield 'redirect' => [new MockResponse('', ['http_code' => 302]), BillingUnavailable::class, BillingUnavailable::class, 'HTTP 302'];
        yield 'timeout' => [new MockResponse('', ['error' => 'timeout']), BillingUnavailable::class, BillingUnavailable::class, 'No answer from the login'];
        yield 'no access token' => [FakeBexio::tokens(['access_token' => null]), BillingUnavailable::class, BillingUnavailable::class, 'not readable'];
    }

    public function test_a_code_without_a_refresh_token_is_no_connection(): void
    {
        $this->expectException(BillingUnavailable::class);

        self::endpoint(FakeBexio::tokens(['refresh_token' => null]))->exchange(self::settings(), 'the-code', 'https://site.test/', 'the-verifier');
    }

    public function test_without_a_client_nothing_is_sent(): void
    {
        $http = new MockHttpClient([]);

        try {
            (new BexioTokenEndpoint($http, new MockClock(self::NOW)))->refresh(new BillingSettingsRow(), 'old-refresh');
            self::fail('Nothing was thrown.');
        } catch (BillingNotConfigured) {
            self::assertSame(0, $http->getRequestsCount());
        }
    }

    #[DataProvider('rows')]
    public function test_a_connection_is_used_before_the_token(BillingSettingsRow $row, string $expected): void
    {
        $config = new BexioConfig(static fn (): BillingSettingsRow => $row, FakeBexio::renewal(new MockClock(self::NOW)));

        self::assertSame($expected, $config->token());
    }

    /**
     * @return iterable<string, array{BillingSettingsRow, string}>
     */
    public static function rows(): iterable
    {
        $connection = new ConnectionTokens('access', new \DateTimeImmutable('2027-01-04 10:01:01'), 'refresh');

        yield 'nothing' => [new BillingSettingsRow(), ''];
        yield 'token only' => [new BillingSettingsRow('pat'), 'pat'];
        yield 'connection only' => [new BillingSettingsRow(connection: $connection), 'access'];
        yield 'both' => [new BillingSettingsRow('pat', connection: $connection), 'access'];
    }

    public function test_a_connection_needs_no_token_for_the_ids(): void
    {
        $row = new BillingSettingsRow(ids: new AccountIds(userId: 3), connection: new ConnectionTokens('access', new \DateTimeImmutable(self::NOW), 'refresh'));

        self::assertSame(['user_id' => 3], (new BexioConfig(static fn (): BillingSettingsRow => $row, FakeBexio::renewal()))->ids('user_id'));
    }

    private static function endpoint(MockResponse $response): BexioTokenEndpoint
    {
        return new BexioTokenEndpoint(new MockHttpClient([$response], 'https://auth.bexio.com'), new MockClock(self::NOW));
    }

    private static function settings(): BillingSettingsRow
    {
        return new BillingSettingsRow(clientId: 'client', clientSecret: self::SECRET);
    }

    /**
     * @return array<array-key, mixed>
     */
    private static function body(MockResponse $response): array
    {
        $body = $response->getRequestOptions()['body'];
        self::assertIsString($body);
        parse_str($body, $fields);

        return $fields;
    }
}
