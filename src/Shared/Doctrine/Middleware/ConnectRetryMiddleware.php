<?php

declare(strict_types=1);

namespace App\Shared\Doctrine\Middleware;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;
use Symfony\Component\Clock\ClockInterface;

/**
 * Repeats a refused connect once (#63). On 2026-11-08 /merkliste and /konto showed the error page
 * on a first request: a php-fpm worker's kept connection had been closed by the database, and a
 * database that is waking refuses the first connect. See docs/operations.md § First-request errors.
 */
final readonly class ConnectRetryMiddleware implements Middleware
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function wrap(Driver $driver): Driver
    {
        return new ConnectRetryDriver($driver, $this->clock);
    }
}
