<?php

declare(strict_types=1);

namespace App\Billing\Adapter\Bexio;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Port\BillingAuthorization;
use App\Billing\ReadModel\BillingSettingsQuery;
use App\Billing\ValueObject\ConnectionTokens;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * OAuth 2.0, authorization code with PKCE: https://docs.bexio.com/#section/Authentication.
 */
final class BexioAuthorization implements BillingAuthorization
{
    private const string PATH = '/realms/bexio/protocol/openid-connect/auth';

    /** `offline_access` is what makes the refresh token outlive the person's session. */
    private const string SCOPES = 'openid profile offline_access contact_edit kb_invoice_edit bank_account_show';

    /** Bexio ends a connection that was not renewed for a year. */
    private const string UNUSED_SINCE = '-7 days';

    public function __construct(
        private readonly BillingSettingsQuery $settings,
        private readonly BexioTokenEndpoint $endpoint,
        private readonly BexioTokenRenewal $renewal,
        private readonly ClockInterface $clock,
        #[Autowire(param: 'billing.bexio_auth_base_uri')]
        private readonly string $baseUri,
    ) {
    }

    public function url(string $returnUrl, string $state, #[\SensitiveParameter] string $verifier): string
    {
        $settings = $this->settings->current();
        if (!$settings->canConnect()) {
            throw BillingNotConfigured::missing('client_id', 'client_secret');
        }

        return $this->baseUri.self::PATH.'?'.http_build_query([
            'response_type' => 'code',
            'client_id' => $settings->clientId,
            'redirect_uri' => $returnUrl,
            'scope' => self::SCOPES,
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ], encoding_type: \PHP_QUERY_RFC3986);
    }

    public function exchange(#[\SensitiveParameter] string $code, string $returnUrl, #[\SensitiveParameter] string $verifier): ConnectionTokens
    {
        return $this->endpoint->exchange($this->settings->current(), $code, $returnUrl, $verifier);
    }

    public function keepAlive(): bool
    {
        $connection = $this->settings->current()->connection;
        if (null === $connection || $connection->expiresAt > $this->clock->now()->modify(self::UNUSED_SINCE)) {
            return false;
        }

        $this->renewal->renew();

        return true;
    }
}
