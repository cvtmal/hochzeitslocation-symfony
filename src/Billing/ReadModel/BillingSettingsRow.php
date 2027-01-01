<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\AccountIds;
use App\Billing\ValueObject\ConnectionTokens;

final readonly class BillingSettingsRow
{
    /**
     * @param ConnectionTokens|null $connection null while nobody has connected the site; then `apiToken` is used
     */
    public function __construct(
        #[\SensitiveParameter]
        public ?string $apiToken = null,
        public ?\DateTimeImmutable $apiTokenStoredAt = null,
        public AccountIds $ids = new AccountIds(),
        public ?string $clientId = null,
        #[\SensitiveParameter]
        public ?string $clientSecret = null,
        #[\SensitiveParameter]
        public ?ConnectionTokens $connection = null,
        public ?\DateTimeImmutable $connectedAt = null,
    ) {
    }

    public function hasAccess(): bool
    {
        return null !== $this->connection || null !== $this->apiToken;
    }

    public function canConnect(): bool
    {
        return null !== $this->clientId && null !== $this->clientSecret;
    }
}
