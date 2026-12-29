<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The names of the regions a listing's `region` filter names, for their chips (#78). Asked only
 * while the filter is set, so an unfiltered listing runs no extra statement; memoized per slug,
 * an unknown slug included. names() asks for all of them in one statement (#20). Tagged kernel.reset by autoconfiguration.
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
        return $this->names([$slug])[$slug] ?? null;
    }

    /**
     * @param list<string> $slugs
     *
     * @return array<string, string> slug → name, without the unknown slugs
     */
    public function names(array $slugs): array
    {
        $missing = array_values(array_filter($slugs, fn (string $slug): bool => !\array_key_exists($slug, $this->names)));
        if ([] !== $missing) {
            /** @var array<string, string> $found */
            $found = $this->connection->fetchAllKeyValue(
                'SELECT slug, name FROM regions WHERE slug IN (:slugs)',
                ['slugs' => $missing],
                ['slugs' => ArrayParameterType::STRING],
            );
            foreach ($missing as $slug) {
                $this->names[$slug] = $found[$slug] ?? null;
            }
        }

        $names = [];
        foreach ($slugs as $slug) {
            if (null !== $name = $this->names[$slug]) {
                $names[$slug] = $name;
            }
        }

        return $names;
    }

    public function reset(): void
    {
        $this->names = [];
    }
}
