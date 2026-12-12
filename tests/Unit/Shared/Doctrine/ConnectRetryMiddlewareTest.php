<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Doctrine;

use App\Shared\Doctrine\Middleware\ConnectRetryMiddleware;
use App\Tests\Support\Doctrine\FailedConnect;
use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

final class ConnectRetryMiddlewareTest extends TestCase
{
    private const string START = '2026-11-08 10:00:00.000000';

    public function test_a_failed_connect_is_repeated_once_after_the_pause(): void
    {
        $calls = 0;
        $connection = $this->createStub(Connection::class);
        $inner = $this->createStub(Driver::class);
        $inner->method('connect')->willReturnCallback(static function () use (&$calls, $connection): Connection {
            if (1 === ++$calls) {
                throw new FailedConnect('connection refused (test)');
            }

            return $connection;
        });
        $clock = self::clock();

        $connected = (new ConnectRetryMiddleware($clock))->wrap($inner)->connect([]);

        self::assertSame($connection, $connected);
        self::assertSame(2, $calls);
        self::assertSame('2026-11-08 10:00:00.200000', self::time($clock));
    }

    public function test_a_second_failure_is_not_repeated(): void
    {
        $calls = 0;
        $inner = $this->createStub(Driver::class);
        $inner->method('connect')->willReturnCallback(static function () use (&$calls): never {
            ++$calls;

            throw new FailedConnect('connection refused (test)');
        });
        $driver = (new ConnectRetryMiddleware(self::clock()))->wrap($inner);

        try {
            $driver->connect([]);
            self::fail('The second failure must reach the caller.');
        } catch (FailedConnect) {
            // A loop here would hold a php-fpm worker for as long as the database is away.
            self::assertSame(2, $calls);
        }
    }

    public function test_a_connect_that_succeeds_is_not_repeated(): void
    {
        $calls = 0;
        $inner = $this->createStub(Driver::class);
        $inner->method('connect')->willReturnCallback(function () use (&$calls): Connection {
            ++$calls;

            return $this->createStub(Connection::class);
        });
        $clock = self::clock();

        (new ConnectRetryMiddleware($clock))->wrap($inner)->connect([]);

        self::assertSame(1, $calls);
        self::assertSame(self::START, self::time($clock));
    }

    public function test_an_error_that_is_not_a_driver_exception_is_not_repeated(): void
    {
        $calls = 0;
        $inner = $this->createStub(Driver::class);
        $inner->method('connect')->willReturnCallback(static function () use (&$calls): never {
            ++$calls;

            throw new \LogicException('not a refused connect');
        });
        $clock = self::clock();
        $driver = (new ConnectRetryMiddleware($clock))->wrap($inner);

        try {
            $driver->connect([]);
            self::fail('The error must reach the caller.');
        } catch (\LogicException) {
            // Only a refused connect is worth a second attempt; a bug would just fail twice.
            self::assertSame(1, $calls);
            self::assertSame(self::START, self::time($clock));
        }
    }

    private static function clock(): MockClock
    {
        return new MockClock(self::START, 'UTC');
    }

    private static function time(MockClock $clock): string
    {
        return $clock->now()->format('Y-m-d H:i:s.u');
    }
}
