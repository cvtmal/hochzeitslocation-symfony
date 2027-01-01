<?php

declare(strict_types=1);

namespace App\Billing\Exception;

use App\Shared\Exception\DomainException;

/**
 * The owner must act: no call works until the configuration is right.
 */
final class BillingNotConfigured extends DomainException
{
    /**
     * @param string $translationKey the sentence for an admin, in the catalogue `billing`
     */
    private function __construct(string $message, public readonly string $translationKey)
    {
        parent::__construct($message);
    }

    public static function missing(string ...$settings): self
    {
        return new self(
            \sprintf('Billing is not configured, set %s. An admin does that in the back office, under «Einstellungen».', implode(', ', $settings)),
            'settings.check.missing',
        );
    }

    public static function tokenRefused(): self
    {
        return new self('The billing system refused the token: it is wrong or has expired.', 'settings.check.token_refused');
    }

    public static function connectionLost(): self
    {
        return new self('The connection to the billing system has ended. An admin connects it again in the back office, under «Einstellungen».', 'settings.check.connection_lost');
    }

    public static function clientRefused(): self
    {
        return new self('The billing system refused the client id or the client secret.', 'settings.check.client_refused');
    }

    public static function rightMissing(): self
    {
        return new self('The token of the billing system lacks a right that this call needs.', 'settings.check.right_missing');
    }
}
