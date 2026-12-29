<?php

declare(strict_types=1);

namespace App\Shared\Routing;

use Symfony\Component\Routing\RouterInterface;

/**
 * The first path segments a slug at the root of the site must not take: the fixed names
 * and the public directories below plus the first segment of every route the app has. For write paths only (a form,
 * a handler, a console command), never for a public request: it loads every route.
 */
final class ReservedPaths
{
    public const array FIXED = ['konto', 'merkliste', 'impressum', 'datenschutz', 'agb', 'ratgeber', 'profi-empfehlungen', 'location', 'locations', 'in-meiner-naehe', 'fuer-locations', 'api', 'admin'];

    /**
     * Directories under public/ that the build, the asset mapper or the image pipeline fill.
     * The web server answers them before the app does, so a page with one of these slugs
     * would be shadowed.
     */
    public const array PUBLIC_DIRECTORIES = ['admin-build', 'assets', 'badge', 'bundles', 'media'];

    /** @var list<string>|null */
    private ?array $all = null;

    public function __construct(
        private readonly RouterInterface $router,
    ) {
    }

    public function isReserved(string $slug): bool
    {
        return \in_array(strtolower($slug), $this->all(), true);
    }

    /**
     * @return list<string> sorted, unique, lower-cased
     */
    public function all(): array
    {
        if (null !== $this->all) {
            return $this->all;
        }

        $segments = [...self::FIXED, ...self::PUBLIC_DIRECTORIES];
        foreach ($this->router->getRouteCollection()->all() as $route) {
            $segment = strtolower(explode('/', ltrim($route->getPath(), '/'))[0]);
            if ('' === $segment || str_contains($segment, '{')) {
                continue;
            }
            $segments[] = $segment;
        }

        $segments = array_values(array_unique($segments));
        sort($segments);

        return $this->all = $segments;
    }
}
