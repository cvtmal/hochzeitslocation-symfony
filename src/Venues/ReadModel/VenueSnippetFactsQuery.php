<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * The facts of the built meta description (#89) for a venue the caller has just loaded, so the id exists.
 *
 * A region counts when the venue states it or its town is in the region's own list. A match by canton or circle
 * does not: «am Vierwaldstättersee» would be false for a venue in the town of Zug. A lake wins over an area.
 */
final class VenueSnippetFactsQuery
{
    private const string SQL = <<<'SQL'
        SELECT t.free_ceremony, t.outdoors, COALESCE(v.overnight_rooms, 0) > 0 OR t.overnight AS overnight, t.garden,
               r.slug AS region_slug, r.name AS region_name, COALESCE(r.is_lake, FALSE) AS region_is_lake
        FROM venues v
        LEFT JOIN towns tw ON tw.id = v.town_id
        CROSS JOIN LATERAL (
            SELECT COALESCE(bool_or(vt.term_group = 'ceremony' AND vt.term_code IN ('free_ceremony', 'free_ceremony_outdoor')), FALSE) AS free_ceremony,
                   COALESCE(bool_or((vt.term_group, vt.term_code) IN (('ceremony', 'free_ceremony_outdoor'), ('amenity', 'outdoor_dining'))), FALSE) AS outdoors,
                   COALESCE(bool_or(vt.term_group = 'amenity' AND vt.term_code = 'overnight'), FALSE) AS overnight,
                   COALESCE(bool_or(vt.term_group = 'surroundings' AND vt.term_code = 'garden'), FALSE) AS garden
            FROM venue_terms vt
            WHERE vt.venue_id = v.id
        ) t
        LEFT JOIN LATERAL (
            SELECT rg.slug, rg.name, rg.is_lake
            FROM venue_regions vr
            JOIN regions rg ON rg.id = vr.region_id
            WHERE vr.venue_id = v.id AND rg.stated
              AND (vr.source = 'stated' OR COALESCE(rg.rule -> 'municipalities' @> to_jsonb(tw.bfs_number), FALSE))
            ORDER BY rg.is_lake DESC, vr.is_primary DESC, rg.name, rg.slug
            LIMIT 1
        ) r ON TRUE
        WHERE v.id = :id
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function for(string $venueId): VenueSnippetFacts
    {
        $row = $this->connection->fetchAssociative(self::SQL, ['id' => $venueId]);
        \assert(\is_array($row));

        return new VenueSnippetFacts(
            (bool) $row['free_ceremony'],
            (bool) $row['outdoors'],
            (bool) $row['overnight'],
            (bool) $row['garden'],
            null === $row['region_slug'] ? null : (string) $row['region_slug'],
            null === $row['region_name'] ? null : (string) $row['region_name'],
            (bool) $row['region_is_lake'],
        );
    }
}
