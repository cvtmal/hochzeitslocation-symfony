<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The near-me page moved from `/hochzeitslocation-in-meiner-naehe` to `/in-meiner-naehe` (#64):
 * the old GET answers one 301 with its query, so a shared search still shows its result.
 */
final class LegacyNearbyPathTest extends WebTestCase
{
    private const string OLD = '/hochzeitslocation-in-meiner-naehe';
    private const string NEW = '/in-meiner-naehe';
    private const string PAGE_CACHE = 'public, s-maxage=86400, stale-if-error=86400, stale-while-revalidate=86400';

    public function test_the_old_path_moves_permanently(): void
    {
        $client = self::createClient();

        $client->request('GET', self::OLD);
        $response = $client->getResponse();

        self::assertSame(301, $response->getStatusCode());
        self::assertSame(self::NEW, $response->headers->get('Location'));
        self::assertSame(self::PAGE_CACHE, $response->headers->get('Cache-Control'));
    }

    public function test_a_position_is_kept_and_the_new_page_answers(): void
    {
        $client = self::createClient();

        $client->request('GET', self::OLD.'?lat=47.23&lng=8.67');
        $response = $client->getResponse();

        self::assertSame(301, $response->getStatusCode());
        self::assertSame(self::NEW.'?lat=47.23&lng=8.67', $response->headers->get('Location'));

        $client->followRedirect();

        self::assertResponseStatusCodeSame(200);
    }
}
