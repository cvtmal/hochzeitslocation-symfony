<?php

declare(strict_types=1);

namespace App\Tests\Support\Doctrine;

use Doctrine\DBAL\Driver\Connection;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;

final class FailingConnectDriver extends AbstractDriverMiddleware
{
    public function connect(#[\SensitiveParameter] array $params): Connection
    {
        FailingConnectMiddleware::onConnect();

        return parent::connect($params);
    }
}
