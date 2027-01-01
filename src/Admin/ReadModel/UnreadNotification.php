<?php

declare(strict_types=1);

namespace App\Admin\ReadModel;

final readonly class UnreadNotification
{
    public function __construct(
        public string $id,
        public string $text,
        public string $path,
    ) {
    }
}
