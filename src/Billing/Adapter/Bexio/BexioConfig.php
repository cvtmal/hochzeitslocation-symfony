<?php

declare(strict_types=1);

namespace App\Billing\Adapter\Bexio;

use App\Billing\Exception\BillingNotConfigured;
use App\Billing\ReadModel\BillingSettingsQuery;
use App\Billing\ReadModel\BillingSettingsRow;
use Symfony\Component\DependencyInjection\Attribute\AutowireCallable;

/**
 * Reads the stored row at each use: the container is built without a table, and a check right after a save sees the
 * new token. A stored connection is used before the access token, also when it has ended: then a person must see it.
 */
final readonly class BexioConfig
{
    /**
     * @param \Closure(): BillingSettingsRow $settings
     */
    public function __construct(
        #[AutowireCallable(service: BillingSettingsQuery::class, method: 'current')]
        private \Closure $settings,
        private BexioTokenRenewal $renewal,
    ) {
    }

    /**
     * Empty while there is neither a connection nor an access token.
     */
    public function token(): string
    {
        $row = ($this->settings)();
        if (null === $row->connection) {
            return $row->apiToken ?? '';
        }

        return $this->renewal->isFresh($row->connection) ? $row->connection->accessToken : $this->renewal->renew();
    }

    /**
     * @return array<string, string> value by setting name, without the token; empty while it is not chosen
     */
    public function settings(): array
    {
        return array_map(static fn (?int $id): string => (string) $id, ($this->settings)()->ids->toArray());
    }

    /**
     * @return array<string, int> id by setting name
     */
    public function ids(string ...$names): array
    {
        $row = ($this->settings)();
        $stored = $row->ids->toArray();
        $missing = $row->hasAccess() ? [] : ['api_token'];
        $ids = [];

        foreach ($names as $name) {
            if (null === $stored[$name]) {
                $missing[] = $name;
            } else {
                $ids[$name] = $stored[$name];
            }
        }

        if ([] !== $missing) {
            throw BillingNotConfigured::missing(...$missing);
        }

        return $ids;
    }
}
