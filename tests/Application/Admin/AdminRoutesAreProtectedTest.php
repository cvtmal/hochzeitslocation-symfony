<?php

declare(strict_types=1);

namespace App\Tests\Application\Admin;

use App\Tests\Support\Admin\AdminSession;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\KernelInterface;
use Zenstruck\Foundry\Test\Factories;

final class AdminRoutesAreProtectedTest extends WebTestCase
{
    use AdminSession;
    use ChecksAdminRoutes;
    use Factories;

    /**
     * Without debug, as in production: most of the walk's thousands of answers are a 403 or a 404, and with debug
     * each of them renders Symfony's exception page with its stack trace.
     *
     * @param array<string, mixed> $options
     */
    protected static function createKernel(array $options = []): KernelInterface
    {
        return parent::createKernel($options + ['debug' => false]);
    }
}
