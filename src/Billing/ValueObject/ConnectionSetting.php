<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

final readonly class ConnectionSetting
{
    /**
     * @param string                   $value   empty while the variable is not set
     * @param array<array-key, string> $choices label by id; PHP turns the key '3' into the int 3, so never compare keys with ===
     */
    public function __construct(
        public string $variable,
        public string $value,
        public array $choices,
    ) {
    }
}
