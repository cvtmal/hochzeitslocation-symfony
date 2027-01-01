<?php

declare(strict_types=1);

namespace App\Admin\Command;

/**
 * Puts one line into a back-office user's bell (S40). The caller writes the text, in German and at most 200
 * characters, and a path that starts with `/admin`. Dispatched inside another handler, it commits with its cause.
 * Not audited, and neither is reading: a notification reports a change, it is none.
 */
final readonly class NotifyUser
{
    public function __construct(
        public string $userId,
        public string $text,
        public string $path,
    ) {
    }
}
