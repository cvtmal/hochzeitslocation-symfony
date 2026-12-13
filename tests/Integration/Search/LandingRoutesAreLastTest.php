<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * D1 of #66: `/{slug}` and `/{region}/hochzeitssaal` catch every root path, so they must stay the
 * only public routes with a placeholder first segment and the last routes the matcher tries
 * (priority -100). Walks the app's own router, so a new route anywhere is checked by itself.
 */
final class LandingRoutesAreLastTest extends KernelTestCase
{
    private const array LANDING_ROUTES = ['listing_landing', 'listing_landing_combo'];

    /** Back office, portal and the dev/test-only tools: not public, and never shadowed by a landing page. */
    private const array NOT_PUBLIC_PREFIXES = ['/admin', '/konto', '/_profiler', '/_wdt', '/_error', '/_styleguide'];

    public function test_only_the_landing_routes_start_with_a_placeholder(): void
    {
        $found = [];
        foreach ($this->publicRoutes() as $name => $route) {
            if (1 === preg_match('#^/\{[^}/]+\}(/|$)#', $route->getPath())) {
                $found[] = $this->canonicalName($name);
            }
        }

        sort($found);
        self::assertSame(self::LANDING_ROUTES, $found);
    }

    public function test_the_landing_routes_come_last_in_the_matchers_order(): void
    {
        $names = array_keys($this->router()->getRouteCollection()->all());
        $last = array_map($this->canonicalName(...), \array_slice($names, -\count(self::LANDING_ROUTES)));
        sort($last);

        self::assertSame(self::LANDING_ROUTES, $last, 'no route may come after the landing routes');
    }

    public function test_every_static_root_path_matches_its_own_route(): void
    {
        $router = $this->router();
        $router->getContext()->setMethod('GET');

        $checked = [];
        foreach ($this->publicRoutes() as $name => $route) {
            $path = $route->getPath();
            if ('/' === $path || 1 !== preg_match('#^/[^/{]+$#', $path)) {
                continue;
            }
            if ([] !== $route->getMethods() && !\in_array('GET', $route->getMethods(), true)) {
                continue;
            }

            $matched = $router->match($path);

            // The matcher reports a localized route by its canonical name (`merkliste`, not `merkliste.de`).
            self::assertSame($this->canonicalName($name), $matched['_route'] ?? null, $path);
            $checked[] = $path;
        }

        foreach (['/locations', '/merkliste', '/impressum', '/datenschutz', '/health', '/in-meiner-naehe', '/sitemap.xml', '/robots.txt', '/hochzeitslocations'] as $path) {
            self::assertContains($path, $checked);
        }
    }

    /**
     * @return array<string, Route>
     */
    private function publicRoutes(): array
    {
        $public = [];
        foreach ($this->router()->getRouteCollection()->all() as $name => $route) {
            foreach (self::NOT_PUBLIC_PREFIXES as $prefix) {
                if ($route->getPath() === $prefix || str_starts_with($route->getPath(), $prefix.'/')) {
                    continue 2;
                }
            }
            $public[$name] = $route;
        }

        self::assertNotSame([], $public);

        return $public;
    }

    /** `listing_landing.de` → `listing_landing`: a localized route is one route per locale. */
    private function canonicalName(string $name): string
    {
        return preg_replace('/\.[a-z]{2}$/', '', $name) ?? $name;
    }

    private function router(): RouterInterface
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);

        return $router;
    }
}
