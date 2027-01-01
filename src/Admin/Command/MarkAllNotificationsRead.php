<?php

declare(strict_types=1);

namespace App\Admin\Command;

final readonly class MarkAllNotificationsRead
{
    public function __construct(
        public string $userId,
    ) {
    }
}
