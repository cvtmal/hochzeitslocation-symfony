<?php

declare(strict_types=1);

namespace App\Billing\ReadModel;

use App\Billing\ValueObject\AccountIds;

final readonly class BillingSettingsRow
{
    public function __construct(
        #[\SensitiveParameter]
        public ?string $apiToken = null,
        public ?\DateTimeImmutable $apiTokenStoredAt = null,
        public AccountIds $ids = new AccountIds(),
    ) {
    }
}
