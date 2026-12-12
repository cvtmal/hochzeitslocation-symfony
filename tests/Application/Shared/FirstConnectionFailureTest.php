<?php

declare(strict_types=1);

namespace App\Tests\Application\Shared;

use App\Tests\Support\Doctrine\FailingConnectMiddleware;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * On 2026-11-08 /merkliste and /konto showed the error page on a first request: the database
 * refused the connect (#63). Here the database refuses the first connect of a request, and the
 * page must still answer.
 *
 * No transaction in setUp, unlike the other application tests: beginTransaction() would open the
 * connection before the request, and the request must make the first connect itself.
 */
final class FirstConnectionFailureTest extends WebTestCase
{
    protected function setUp(): void
    {
        FailingConnectMiddleware::reset();
    }

    protected function tearDown(): void
    {
        FailingConnectMiddleware::reset();
        parent::tearDown();
    }

    public function test_the_merkliste_with_a_saved_venue_survives_a_failed_first_connection(): void
    {
        $client = self::createClient();
        // No venue has this number; the listing query runs all the same.
        $client->getCookieJar()->set(new Cookie('merkliste', '987654', null, '/', 'localhost'));
        FailingConnectMiddleware::failNext();

        $client->request('GET', '/merkliste');

        self::assertResponseStatusCodeSame(200);
        // One refused attempt and its one repeat.
        self::assertSame(2, FailingConnectMiddleware::attempts());
    }

    public function test_the_konto_login_page_needs_no_connection(): void
    {
        $client = self::createClient();
        FailingConnectMiddleware::failNext();

        $client->request('GET', '/konto/anmelden');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, FailingConnectMiddleware::attempts());
    }

    public function test_the_empty_merkliste_needs_no_connection(): void
    {
        $client = self::createClient();
        FailingConnectMiddleware::failNext();

        $client->request('GET', '/merkliste');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(0, FailingConnectMiddleware::attempts());
    }
}
