<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

final readonly class ConnectionCheck
{
    /**
     * @param list<ConnectionSetting> $settings
     */
    public function __construct(
        public string $account,
        public string $user,
        public array $settings,
    ) {
    }
}
