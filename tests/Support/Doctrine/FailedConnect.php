<?php

declare(strict_types=1);

namespace App\Tests\Support\Doctrine;

use Doctrine\DBAL\Driver\Exception as DriverException;

/**
 * What a driver throws when the database refuses a connect. An own class, because DBAL's concrete
 * driver exceptions are internal.
 */
final class FailedConnect extends \RuntimeException implements DriverException
{
    public function getSQLState(): string
    {
        // connection_failure, the state of a refused connect.
        return '08006';
    }
}
