<?php

declare(strict_types=1);

namespace App\Billing\Adapter\Bexio;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ReadModel\BillingSettingsQuery;
use App\Billing\ValueObject\ConnectionTokens;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception\LockWaitTimeoutException;
use Symfony\Component\Clock\ClockInterface;

/**
 * Renews the access token and stores the answer, over a database connection of its own.
 *
 * Handlers call Bexio inside the transaction of `command.bus`. If that one rolled back, a refresh token that replaced
 * the old one would be lost, and with it the connection. The row lock lets one process renew at a time; the others
 * wait and then find the new token.
 */
final class BexioTokenRenewal
{
    /** A token that ends sooner than this could end on its way to Bexio. */
    private const string MARGIN = '+60 seconds';

    /** Longer than one renewal may take (`max_duration` of bexio_auth.client). */
    private const string LOCK_TIMEOUT = '20s';

    public function __construct(
        private readonly Connection $connection,
        private readonly BexioTokenEndpoint $endpoint,
        private readonly ClockInterface $clock,
    ) {
    }

    public function isFresh(ConnectionTokens $tokens): bool
    {
        return $tokens->expiresAt > $this->clock->now()->modify(self::MARGIN);
    }

    /**
     * @return string a valid access token
     */
    public function renew(): string
    {
        $own = DriverManager::getConnection($this->connection->getParams(), $this->connection->getConfiguration());

        try {
            return $own->transactional(fn (Connection $own): string => $this->renewLocked($own));
        } catch (LockWaitTimeoutException $exception) {
            throw BillingUnavailable::because('Another process is renewing the connection.', $exception);
        } finally {
            $own->close();
        }
    }

    private function renewLocked(Connection $own): string
    {
        $own->executeStatement(\sprintf("SET LOCAL lock_timeout = '%s'", self::LOCK_TIMEOUT));
        $own->executeQuery("SELECT 1 FROM billing_settings WHERE system = 'bexio' FOR UPDATE");

        // Read only now: whoever held the lock may have renewed or ended the connection.
        $settings = (new BillingSettingsQuery($own))->current();
        $tokens = $settings->connection ?? throw BillingNotConfigured::connectionLost();
        if ($this->isFresh($tokens)) {
            return $tokens->accessToken;
        }

        $renewed = $this->endpoint->refresh($settings, $tokens->refreshToken);
        $own->executeStatement(<<<'SQL'
            UPDATE billing_settings
            SET oauth_access_token = :access, oauth_access_token_expires_at = :expires, oauth_refresh_token = :refresh, updated_at = CURRENT_TIMESTAMP
            WHERE system = 'bexio'
            SQL, [
            'access' => $renewed->accessToken,
            'expires' => $renewed->expiresAt->format(\DATE_ATOM),
            'refresh' => $renewed->refreshToken,
        ]);

        return $renewed->accessToken;
    }
}
