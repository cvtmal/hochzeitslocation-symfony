<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Routing;

use App\Shared\Routing\ReservedPaths;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Symfony\Component\Routing\RouterInterface;

final class ReservedPathsTest extends TestCase
{
    private const array PATHS = ['/', '/konto/login', '/Merkliste', '/{slug}', '/sitemap-venues-{n}.xml', '/robots.txt', '/_search/towns'];

    public function test_first_segments_of_the_routes_are_reserved(): void
    {
        $reserved = $this->reservedPaths(self::PATHS);

        self::assertTrue($reserved->isReserved('konto'));
        self::assertTrue($reserved->isReserved('merkliste'));
        self::assertTrue($reserved->isReserved('robots.txt'));
        self::assertTrue($reserved->isReserved('_search'));
    }

    public function test_empty_and_placeholder_segments_are_left_out(): void
    {
        $all = $this->reservedPaths(self::PATHS)->all();

        self::assertNotContains('{slug}', $all);
        self::assertNotContains('', $all);
        self::assertNotContains('sitemap-venues-{n}.xml', $all);
    }

    public function test_every_fixed_name_is_reserved_without_a_route(): void
    {
        $reserved = $this->reservedPaths([]);

        foreach (ReservedPaths::FIXED as $name) {
            self::assertTrue($reserved->isReserved($name), $name);
        }
        $sorted = [...ReservedPaths::FIXED, ...ReservedPaths::PUBLIC_DIRECTORIES];
        sort($sorted);
        self::assertSame($sorted, $reserved->all());
    }

    #[DataProvider('publicDirectories')]
    public function test_public_directories_are_reserved(string $name): void
    {
        self::assertTrue($this->reservedPaths([])->isReserved($name), $name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publicDirectories(): iterable
    {
        yield 'admin-build' => ['admin-build'];
        yield 'assets' => ['assets'];
        yield 'badge' => ['badge'];
        yield 'bundles' => ['bundles'];
        yield 'media' => ['media'];
        yield 'Media, upper case' => ['Media'];
    }

    public function test_the_comparison_ignores_case(): void
    {
        self::assertTrue($this->reservedPaths(self::PATHS)->isReserved('Konto'));
    }

    public function test_a_name_that_is_neither_fixed_nor_a_route_is_free(): void
    {
        self::assertFalse($this->reservedPaths(self::PATHS)->isReserved('luzern'));
    }

    public function test_all_is_sorted_and_unique(): void
    {
        $all = $this->reservedPaths(self::PATHS)->all();

        $expected = array_values(array_unique($all));
        sort($expected);
        self::assertSame($expected, $all);
        self::assertSame(1, \count(array_keys($all, 'konto', true)));
        self::assertSame(1, \count(array_keys($all, 'merkliste', true)));
    }

    public function test_fixed_is_the_thirteen_names(): void
    {
        self::assertSame(
            ['konto', 'merkliste', 'impressum', 'datenschutz', 'agb', 'ratgeber', 'profi-empfehlungen', 'location', 'locations', 'in-meiner-naehe', 'fuer-locations', 'api', 'admin'],
            ReservedPaths::FIXED,
        );
    }

    /**
     * @param list<string> $paths
     */
    private function reservedPaths(array $paths): ReservedPaths
    {
        $routes = new RouteCollection();
        foreach ($paths as $index => $path) {
            $routes->add('route_'.$index, new Route($path));
        }

        $router = self::createStub(RouterInterface::class);
        $router->method('getRouteCollection')->willReturn($routes);

        return new ReservedPaths($router);
    }
}
