<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * Every venue of the database for `app:crm:export-eventlokale-venues`: content folders, CMS and `/konto`
 * creations alike, published or not, so the export never lists a venue twice. Read once per run. Most
 * venues hold no ZIP of their own, so `zips` are the venue's and every ZIP of its town.
 */
final class ListedVenueQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<ListedVenue> by number
     */
    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT v.number, geo_fold_de(v.name) AS name_key, lower(v.inquiry_email) AS email, v.website,
                   (SELECT string_agg(z.zip, ',' ORDER BY z.zip)
                    FROM (SELECT v.zip WHERE v.zip IS NOT NULL UNION SELECT tz.zip FROM town_zips tz WHERE tz.town_id = v.town_id) z) AS zips,
                   CASE WHEN v.coordinates_from_town THEN NULL ELSE v.lat END AS lat,
                   CASE WHEN v.coordinates_from_town THEN NULL ELSE v.lng END AS lng,
                   v.content_key
            FROM venues v
            ORDER BY v.number
            SQL);

        return array_map(static fn (array $row): ListedVenue => new ListedVenue(
            (int) $row['number'],
            (string) $row['name_key'],
            null === $row['zips'] ? [] : explode(',', (string) $row['zips']),
            null === $row['email'] ? null : (string) $row['email'],
            null === $row['website'] ? null : (string) $row['website'],
            null === $row['lat'] ? null : (float) $row['lat'],
            null === $row['lng'] ? null : (float) $row['lng'],
            null === $row['content_key'] ? null : (string) $row['content_key'],
        ), $rows);
    }
}
