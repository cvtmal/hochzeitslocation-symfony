<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * The towns of the crawl's ZIPs in one statement, so the listings export picks each venue's town the way
 * the content import will resolve it (`TownRepository::findByZipAndName()`: any ZIP of the town, the name
 * folded by `geo_fold_de()`).
 */
final class ZipTownQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @param list<string> $zips
     *
     * @return array<int|string, list<ZipTown>> ZIP → its towns by name (PHP keeps a numeric key as an integer); a ZIP without a town is missing
     */
    public function byZip(array $zips): array
    {
        $zips = array_values(array_unique($zips));
        if ([] === $zips) {
            return [];
        }

        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT tz.zip, t.name, geo_fold_de(t.name) AS name_key, t.canton_code
                FROM town_zips tz
                JOIN towns t ON t.id = tz.town_id
                WHERE tz.zip IN (:zips)
                ORDER BY tz.zip, t.name, t.id
                SQL,
            ['zips' => $zips],
            ['zips' => ArrayParameterType::STRING],
        );

        $towns = [];
        foreach ($rows as $row) {
            $towns[(string) $row['zip']][] = new ZipTown((string) $row['name'], (string) $row['name_key'], strtolower((string) $row['canton_code']));
        }

        return $towns;
    }
}
