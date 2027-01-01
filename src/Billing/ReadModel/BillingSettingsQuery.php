<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\AccountIds;
use App\Billing\ValueObject\ConnectionTokens;
use Doctrine\DBAL\Connection;

/**
 * The stored settings of the billing system, for the settings screen and the adapter.
 */
final class BillingSettingsQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * Without a stored row everything is null.
     */
    public function current(): BillingSettingsRow
    {
        $row = $this->connection->fetchAssociative(<<<'SQL'
            SELECT api_token, api_token_stored_at, oauth_client_id, oauth_client_secret, oauth_access_token, oauth_access_token_expires_at,
                oauth_refresh_token, oauth_connected_at, user_id, language_id, bank_account_id, currency_id, payment_type_id, account_id, tax_id
            FROM billing_settings
            WHERE system = 'bexio'
            SQL);

        if (false === $row) {
            return new BillingSettingsRow();
        }

        $ids = [];
        foreach (array_keys((new AccountIds())->toArray()) as $name) {
            $ids[$name] = null === $row[$name] ? null : (int) $row[$name];
        }

        return new BillingSettingsRow(
            self::text($row['api_token']),
            self::time($row['api_token_stored_at']),
            AccountIds::fromArray($ids),
            self::text($row['oauth_client_id']),
            self::text($row['oauth_client_secret']),
            self::connection($row),
            self::time($row['oauth_connected_at']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function connection(#[\SensitiveParameter] array $row): ?ConnectionTokens
    {
        $accessToken = self::text($row['oauth_access_token']);
        $expiresAt = self::time($row['oauth_access_token_expires_at']);
        $refreshToken = self::text($row['oauth_refresh_token']);

        return null === $accessToken || null === $expiresAt || null === $refreshToken
            ? null
            : new ConnectionTokens($accessToken, $expiresAt, $refreshToken);
    }

    private static function text(#[\SensitiveParameter] mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    private static function time(mixed $value): ?\DateTimeImmutable
    {
        return \is_string($value) ? new \DateTimeImmutable($value) : null;
    }
}
