<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Search\LegacyLandingTargets;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The full list moved from `/hochzeitslocations` to `/locations` (#66, research D15): the old GET
 * answers one 301 with its query, so a shared filter state still shows its result. v1's landing
 * paths below it answer one 301 each, without their query, to a target that answers 200 itself.
 */
final class LegacyListingPathTest extends WebTestCase
{
    private const string OLD = '/hochzeitslocations';
    private const string NEW = '/locations';
    private const string PAGE_CACHE = 'public, s-maxage=86400, stale-if-error=86400, stale-while-revalidate=86400';
    private const string MISSING_CACHE = 'public, s-maxage=3600';

    public function test_the_old_path_moves_permanently(): void
    {
        $client = self::createClient();

        $client->request('GET', self::OLD);
        $response = $client->getResponse();

        self::assertSame(301, $response->getStatusCode());
        self::assertSame(self::NEW, $response->headers->get('Location'));
        self::assertSame(self::PAGE_CACHE, $response->headers->get('Cache-Control'));
    }

    public function test_the_query_is_kept_and_the_new_page_answers(): void
    {
        $client = self::createClient();

        $client->request('GET', self::OLD.'?guests=50');
        $response = $client->getResponse();

        self::assertSame(301, $response->getStatusCode());
        self::assertSame(self::NEW.'?guests=50', $response->headers->get('Location'));

        $client->followRedirect();

        self::assertResponseStatusCodeSame(200);
    }

    /**
     * @return iterable<string, array{string, string}> old slug, expected Location
     */
    public static function landingSlugs(): iterable
    {
        foreach (LegacyLandingTargets::CANTON_REGION as $canton => $region) {
            yield "canton {$canton}" => [$canton, '/'.$region];
        }
        foreach (LegacyLandingTargets::CANTON_FILTER as $canton => $code) {
            yield "canton {$canton}" => [$canton, self::NEW.'?canton='.$code];
        }
        foreach (LegacyLandingTargets::KIND_SLUGS as $slug => $kind) {
            $page = LegacyLandingTargets::KIND_PAGE[$kind] ?? null;
            yield "kind {$slug}" => [$slug, null !== $page ? '/'.$page : self::NEW.'?'.http_build_query(['kind' => [$kind]], '', '&', \PHP_QUERY_RFC3986)];
        }
    }

    #[DataProvider('landingSlugs')]
    public function test_an_old_landing_page_moves_in_one_hop(string $slug, string $location): void
    {
        $client = self::createClient();

        self::assertMovesInOneHop($client, self::OLD.'/'.$slug.'?guests=50', $location);
    }

    public function test_a_kind_slug_that_is_also_a_combo_path_moves_to_its_kind(): void
    {
        $client = self::createClient();

        self::assertMovesInOneHop($client, self::OLD.'/hochzeitssaal', '/hochzeitssaal');
    }

    public function test_an_old_town_page_moves_to_the_town_alone(): void
    {
        $client = self::createClient();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $id = $connection->fetchOne("SELECT id FROM towns WHERE canton_code = 'lu' AND slug = 'luzern'");
        self::assertIsString($id);

        self::assertMovesInOneHop($client, self::OLD.'/luzern/luzern?guests=50', self::NEW.'?place='.$id.'&radius=0');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownPaths(): iterable
    {
        yield 'unknown slug' => [self::OLD.'/gibt-es-nicht'];
        yield 'a region slug that is no canton' => [self::OLD.'/ostschweiz'];
        yield 'unknown town' => [self::OLD.'/zuerich/gibt-es-nicht'];
        yield 'a town of another canton' => [self::OLD.'/bern/zuerich'];
        yield 'unknown canton' => [self::OLD.'/gibt-es-nicht/zuerich'];
    }

    #[DataProvider('unknownPaths')]
    public function test_an_unknown_old_landing_page_is_not_found(string $path): void
    {
        $client = self::createClient();

        $client->request('GET', $path);

        self::assertResponseStatusCodeSame(404);
        self::assertSame(self::MISSING_CACHE, $client->getResponse()->headers->get('Cache-Control'));
    }

    private static function assertMovesInOneHop(KernelBrowser $client, string $old, string $location): void
    {
        $client->request('GET', $old);
        $response = $client->getResponse();

        self::assertSame(301, $response->getStatusCode(), $old);
        self::assertSame($location, $response->headers->get('Location'), $old);
        self::assertSame(self::PAGE_CACHE, $response->headers->get('Cache-Control'), $old);

        $client->request('GET', $location);

        self::assertSame(200, $client->getResponse()->getStatusCode(), $location);
    }
}
