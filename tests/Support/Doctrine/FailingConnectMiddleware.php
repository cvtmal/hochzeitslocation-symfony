<?php

declare(strict_types=1);

namespace App\Tests\Support\Doctrine;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware;

/**
 * Refuses the next connect() on demand and counts every attempt (#63). Inert unless a test arms
 * it. The state is static, because the kernel builds the middleware inside the container, where a
 * test cannot reach the instance before the first connection is made.
 */
final class FailingConnectMiddleware implements Middleware
{
    private static int $failuresLeft = 0;

    private static int $attempts = 0;

    public static function failNext(int $times = 1): void
    {
        self::$failuresLeft = $times;
    }

    public static function attempts(): int
    {
        return self::$attempts;
    }

    public static function reset(): void
    {
        self::$failuresLeft = 0;
        self::$attempts = 0;
    }

    public static function onConnect(): void
    {
        ++self::$attempts;

        if (self::$failuresLeft > 0) {
            --self::$failuresLeft;

            throw new FailedConnect('connection refused (test)');
        }
    }

    public function wrap(Driver $driver): Driver
    {
        return new FailingConnectDriver($driver);
    }
}
