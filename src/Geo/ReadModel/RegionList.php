<?php

declare(strict_types=1);

namespace App\Geo\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * Region options: the regions with `stated` set (those a venue is put in by hand, because no
 * rule can decide them), and the hubs (#84, the region select of the partner form).
 */
final class RegionList
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<RegionOption> by name
     */
    public function stated(): array
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, slug, name FROM regions WHERE stated ORDER BY name, slug');

        return array_map(self::option(...), $rows);
    }

    /**
     * @return list<RegionOption> the hubs, by name
     */
    public function hubs(): array
    {
        $rows = $this->connection->fetchAllAssociative("SELECT id, slug, name FROM regions WHERE type = 'hub' ORDER BY name, slug");

        return array_map(self::option(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function option(array $row): RegionOption
    {
        \assert(\is_string($row['id']));
        \assert(\is_string($row['slug']));
        \assert(\is_string($row['name']));

        return new RegionOption($row['id'], $row['slug'], $row['name']);
    }
}
