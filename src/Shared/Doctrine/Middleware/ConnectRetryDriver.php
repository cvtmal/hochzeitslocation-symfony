<?php

declare(strict_types=1);

namespace App\Shared\Doctrine\Middleware;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Exception as DriverException;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Symfony\Component\Clock\ClockInterface;

final class ConnectRetryDriver extends AbstractDriverMiddleware
{
    private const float PAUSE_SECONDS = 0.2;

    public function __construct(
        Driver $driver,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct($driver);
    }

    public function connect(#[\SensitiveParameter] array $params): Connection
    {
        try {
            return parent::connect($params);
        } catch (DriverException) {
            // A database that is waking or has just dropped its connections refuses the first
            // attempt. One repeat, never a loop, and never around a query (#63).
            $this->clock->sleep(self::PAUSE_SECONDS);

            return parent::connect($params);
        }
    }
}
