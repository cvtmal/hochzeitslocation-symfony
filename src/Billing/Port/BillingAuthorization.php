<?php

declare(strict_types=1);

namespace App\Billing\Port;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ValueObject\ConnectionTokens;

/**
 * Lets the site into the billing system for good: a person agrees once over there, and the adapter renews the access
 * by itself from then on.
 */
interface BillingAuthorization
{
    /**
     * Where the person agrees. They come back to $returnUrl with a code and $state.
     *
     * @param string $verifier 43 to 128 characters of A-Z a-z 0-9 - . _ ~, new for every try and kept for exchange()
     *
     * @throws BillingNotConfigured while the client is not stored
     */
    public function url(string $returnUrl, string $state, #[\SensitiveParameter] string $verifier): string;

    /**
     * Turns the code into tokens and stores nothing. A code works once.
     *
     * @throws BillingNotConfigured
     * @throws BillingRequestRefused the code is used, too old or not ours: start again with url()
     * @throws BillingUnavailable
     */
    public function exchange(#[\SensitiveParameter] string $code, string $returnUrl, #[\SensitiveParameter] string $verifier): ConnectionTokens;

    /**
     * Renews a connection that nothing has used for a while, because an unused one ends over there. For a nightly job.
     *
     * @return bool whether it was renewed; false also without a connection
     *
     * @throws BillingNotConfigured the connection has ended, and a person must connect again
     * @throws BillingUnavailable
     */
    public function keepAlive(): bool;
}
