<?php

declare(strict_types=1);

namespace App\Billing\Adapter\Bexio;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ReadModel\BillingSettingsRow;
use App\Billing\ValueObject\ConnectionTokens;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The token endpoint of Bexio's login server. Of a refusal only the OAuth error code gets into an exception.
 */
final class BexioTokenEndpoint
{
    private const string PATH = '/realms/bexio/protocol/openid-connect/token';

    /** Bexio does not document the lifetime; this one is used if an answer does not name it. */
    private const int DEFAULT_LIFETIME_SECONDS = 300;

    public function __construct(
        private readonly HttpClientInterface $bexioAuthClient,
        private readonly ClockInterface $clock,
    ) {
    }

    public function exchange(BillingSettingsRow $settings, #[\SensitiveParameter] string $code, string $returnUrl, #[\SensitiveParameter] string $verifier): ConnectionTokens
    {
        return $this->tokens($settings, null, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $returnUrl,
            'code_verifier' => $verifier,
        ]);
    }

    /**
     * Bexio asks to replace the refresh token by the one in the answer. An answer without one leaves the old one valid.
     */
    public function refresh(BillingSettingsRow $settings, #[\SensitiveParameter] string $refreshToken): ConnectionTokens
    {
        try {
            return $this->tokens($settings, $refreshToken, ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
        } catch (BillingRequestRefused) {
            throw BillingNotConfigured::connectionLost();
        }
    }

    /**
     * @param array<string, string> $grant
     */
    private function tokens(BillingSettingsRow $settings, #[\SensitiveParameter] ?string $oldRefreshToken, #[\SensitiveParameter] array $grant): ConnectionTokens
    {
        if (null === $settings->clientId || null === $settings->clientSecret) {
            throw BillingNotConfigured::missing('client_id', 'client_secret');
        }

        $now = $this->clock->now();

        try {
            $response = $this->bexioAuthClient->request('POST', self::PATH, [
                'body' => [...$grant, 'client_id' => $settings->clientId, 'client_secret' => $settings->clientSecret],
            ]);
            $status = $response->getStatusCode();
            $answer = json_decode($response->getContent(false), true);
        } catch (TransportExceptionInterface $exception) {
            throw BillingUnavailable::because('No answer from the login.', $exception);
        }

        $answer = \is_array($answer) ? $answer : [];

        if (200 !== $status) {
            $error = $answer['error'] ?? null;

            throw match (true) {
                429 === $status, $status < 400, $status >= 500 => BillingUnavailable::because('The login answered HTTP '.$status),
                \in_array($error, ['invalid_client', 'unauthorized_client'], true) => BillingNotConfigured::clientRefused(),
                default => BillingRequestRefused::because(\is_string($error) ? $error : 'HTTP '.$status),
            };
        }

        $accessToken = $answer['access_token'] ?? null;
        $refreshToken = $answer['refresh_token'] ?? $oldRefreshToken;
        $lifetime = $answer['expires_in'] ?? self::DEFAULT_LIFETIME_SECONDS;

        if (!\is_string($accessToken) || '' === $accessToken || !\is_string($refreshToken) || '' === $refreshToken || !\is_int($lifetime)) {
            throw BillingUnavailable::because('The answer of the login is not readable.');
        }

        return new ConnectionTokens($accessToken, $now->modify(\sprintf('+%d seconds', max(0, $lifetime))), $refreshToken);
    }
}
