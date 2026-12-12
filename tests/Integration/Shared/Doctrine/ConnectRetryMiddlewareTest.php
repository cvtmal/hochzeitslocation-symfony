<?php

declare(strict_types=1);

namespace App\Tests\Integration\Shared\Doctrine;

use App\Shared\Doctrine\Middleware\ConnectRetryMiddleware;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The unit test hands the middleware its driver; this one pins that the application's own
 * connection is built with it (#63).
 */
final class ConnectRetryMiddlewareTest extends KernelTestCase
{
    public function test_the_application_connection_runs_through_the_middleware(): void
    {
        $middlewares = $this->connection()->getConfiguration()->getMiddlewares();

        self::assertCount(1, array_filter($middlewares, static fn (object $m): bool => $m instanceof ConnectRetryMiddleware));
    }

    private function connection(): Connection
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
