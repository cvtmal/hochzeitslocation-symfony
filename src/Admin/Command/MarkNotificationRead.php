<?php

declare(strict_types=1);

namespace App\Admin\Command;

final readonly class MarkNotificationRead
{
    public function __construct(
        public string $id,
        public string $userId,
    ) {
    }
}
