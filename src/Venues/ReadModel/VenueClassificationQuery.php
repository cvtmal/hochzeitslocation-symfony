<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Venues\CommandHandler\ChangeVenueTermsHandler;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;

/**
 * One venue's Haupt-Art, filter terms, Apéro-Location, stale token, lake regions and town, for the
 * classification import (#68). The import matches the sheet's slugs with
 * `VenueDetailQuery::resolveSlug()` and reads the matched venue here, one statement per venue.
 */
final class VenueClassificationQuery
{
    private const string SQL = <<<'SQL'
        SELECT v.number, EXTRACT(EPOCH FROM v.updated_at)::bigint::text AS loaded_at, v.status, v.main_kind,
               v.apero_location, v.town_id IS NOT NULL AS has_town,
               COALESCE((SELECT t.slug FROM venue_translations t WHERE t.venue_id = v.id AND t.locale = 'de'), '') AS slug,
               EXISTS (SELECT 1 FROM venue_regions vr JOIN regions r ON r.id = vr.region_id
                       WHERE vr.venue_id = v.id AND r.is_lake) AS in_lake_region,
               (SELECT COALESCE(jsonb_agg(jsonb_build_object('group', vt.term_group, 'code', vt.term_code, 'main', vt.is_main)
                                          ORDER BY vt.term_group, vt.term_code), '[]')
                FROM venue_terms vt WHERE vt.venue_id = v.id AND vt.term_group IN (:groups)) AS terms
        FROM venues v
        WHERE v.number = :number
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function forNumber(int $number): ?VenueClassificationState
    {
        $groups = array_map(static fn (TermGroup $group): string => $group->value, ChangeVenueTermsHandler::GROUPS);
        $row = $this->connection->fetchAssociative(
            self::SQL,
            ['number' => $number, 'groups' => $groups],
            ['groups' => ArrayParameterType::STRING],
        );
        if (false === $row) {
            return null;
        }

        $terms = array_fill_keys($groups, []);
        $main = array_fill_keys($groups, null);
        $decoded = json_decode((string) $row['terms'], true, flags: \JSON_THROW_ON_ERROR);
        \assert(\is_array($decoded));
        foreach ($decoded as $term) {
            \assert(\is_array($term) && \is_string($term['group']) && \is_string($term['code']) && \is_bool($term['main']));
            $terms[$term['group']][] = $term['code'];
            if ($term['main']) {
                $main[$term['group']] = $term['code'];
            }
        }
        foreach ($terms as &$codes) {
            sort($codes); // byte order, as the import compares; the SQL order follows the collation
        }
        unset($codes);

        return new VenueClassificationState(
            number: (int) $row['number'],
            slug: (string) $row['slug'],
            loadedAt: (string) $row['loaded_at'],
            published: VenueStatus::Published->value === $row['status'],
            mainKind: null === $row['main_kind'] ? null : (string) $row['main_kind'],
            aperoLocation: (bool) $row['apero_location'],
            terms: $terms,
            main: $main,
            inLakeRegion: (bool) $row['in_lake_region'],
            hasTown: (bool) $row['has_town'],
        );
    }
}
