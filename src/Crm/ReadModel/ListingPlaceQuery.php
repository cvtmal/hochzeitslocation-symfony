<?php

declare(strict_types=1);

namespace App\Crm\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * The Google place IDs of the venues made from the eventlokale crawl, by content key, for
 * `app:crm:download-listing-photos`. The place ID lives in the database only (it is outside the content
 * format), so the folders alone cannot tell which venue has one.
 */
final class ListingPlaceQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return array<string, ?string> content key → place ID, null without one; a venue not imported yet is missing
     */
    public function placeIds(): array
    {
        $rows = $this->connection->fetchAllKeyValue(<<<'SQL'
            SELECT content_key, google_place_id
            FROM venues
            WHERE content_key ~ '-el[1-9][0-9]*$'
            ORDER BY content_key
            SQL);

        $placeIds = [];
        foreach ($rows as $key => $placeId) {
            $placeIds[(string) $key] = null === $placeId ? null : (string) $placeId;
        }

        return $placeIds;
    }
}
