<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;

/**
 * The "komplett ausgefüllten" venues of issue #23, which `app:venues:grant-premium` gives Premium: published,
 * imported from the owner's content folders, with at least one gallery photo.
 *
 * - A venue made in the CMS or the portal has no `content_key`.
 * - A Gratis listing made from the eventlokale crawl has a key that ends in `-el<id>` (`Crm\EventlokaleVenueMapper`);
 *   it holds facts only and is not one of them.
 * - A gallery photo is a `venue_photos` row with no room, the same rule as the profile's cover.
 */
final class CompleteVenuesQuery
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<CompleteVenue> by venue number
     */
    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT v.number, v.package, v.package_granted
                FROM venues v
                WHERE v.status = :published
                  AND v.content_key IS NOT NULL
                  AND v.content_key !~ '-el[1-9][0-9]*$'
                  AND EXISTS (SELECT 1 FROM venue_photos p WHERE p.venue_id = v.id AND p.room_id IS NULL)
                ORDER BY v.number
                SQL,
            ['published' => VenueStatus::Published->value],
        );

        return array_map(static fn (array $row): CompleteVenue => new CompleteVenue(
            (int) $row['number'],
            Package::from((string) $row['package']),
            (bool) $row['package_granted'],
        ), $rows);
    }
}
