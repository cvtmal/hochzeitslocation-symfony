<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The name of the region a listing's `region` filter names, for its chip (#78). Asked only
 * while the filter is set, so an unfiltered listing runs no extra statement; memoized per slug,
 * an unknown slug included. Tagged kernel.reset by autoconfiguration.
 */
final class RegionNameQuery implements ResetInterface
{
    /** @var array<string, string|null> slug → name, null for an unknown slug */
    private array $names = [];

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function name(string $slug): ?string
    {
        if (!\array_key_exists($slug, $this->names)) {
            $name = $this->connection->fetchOne('SELECT name FROM regions WHERE slug = :slug', ['slug' => $slug]);
            $this->names[$slug] = \is_string($name) ? $name : null;
        }

        return $this->names[$slug];
    }

    public function reset(): void
    {
        $this->names = [];
    }
}
