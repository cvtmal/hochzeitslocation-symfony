<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\AccountIds;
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
            SELECT api_token, api_token_stored_at, user_id, language_id, bank_account_id, currency_id, payment_type_id, account_id, tax_id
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
            null === $row['api_token'] ? null : (string) $row['api_token'],
            null === $row['api_token_stored_at'] ? null : new \DateTimeImmutable((string) $row['api_token_stored_at']),
            AccountIds::fromArray($ids),
        );
    }
}
