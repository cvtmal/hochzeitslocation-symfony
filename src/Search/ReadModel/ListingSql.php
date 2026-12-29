<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Venues\ValueObject\Access;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\ParameterType;

/**
 * The listing's filter as SQL fragments over `venues v`, shared by the card and the count
 * query so the two can never disagree.
 *
 * - Published means status published and a translation in the default locale (the card
 *   needs a slug and a summary).
 * - Groups combine with AND; inside a group setting, kind, style and price are OR, the other
 *   term groups and access AND. A kind matches the venue's Haupt-Art (venues.main_kind) or one
 *   of its weitere Arten (terms of the group kind). Guests pick a GuestBand on capacity_max alone (#51);
 *   the column capacity_min is not read. The parameter `capacity_min` is "room for at least N":
 *   capacity_max >= N (#66). No curfew means the venue stated it: has_curfew NULL is unknown
 *   and never matches; the same holds for party (NULL never matches) and menu (menu_from_rappen
 *   NULL never matches).
 * - A price level and the menu price match only a venue that shows its prices
 *   (Package::showsPrices(), D-035): a free venue's price_level and menu price are not shown,
 *   so they are not filter values either.
 * - Kids (#78) is a kids' room (amenity) or a playground (surroundings), either one.
 * - The ceremony code free_ceremony («freie Trauung möglich», D14 of #79) is drinnen or draussen,
 *   either one; free_ceremony_outdoor is draussen only. The other ceremony codes stay AND.
 * - The amenity code external_caterers is an alias (SearchCriteria::ALIAS_CODES, #83): a catering
 *   that allows one's own caterer (OWN_CATERER); catering NULL is unknown and never matches.
 * - A region matches the venues with a venue_regions row of exactly that region; a parent
 *   region's children are not walked, because the region rules already give a venue both rows
 *   (#66). An unknown slug matches nothing, as an unknown place does.
 * - The radius centre is a joined MATERIALIZED CTE (`centre c`): only that shape lets the
 *   planner use idx_venues_earth. An unknown town or ZIP leaves the CTE empty, so 0 rows.
 *
 * Only code-defined identifiers are interpolated; every value is a bound parameter.
 */
final readonly class ListingSql
{
    /** Term groups whose values match any of (OR); every other filtered group needs all (AND). */
    private const OR_GROUPS = [TermGroup::Setting, TermGroup::Kind, TermGroup::Style];

    /** `party=1`: the venue allows a party, without or with limits (PartyAllowed yes, limited). */
    public const PARTY = "v.party IN ('yes', 'limited')";

    /** `kids=1`: a kids' room or a playground. */
    public const KIDS = "EXISTS (SELECT 1 FROM venue_terms k WHERE k.venue_id = v.id AND ((k.term_group = 'amenity' AND k.term_code = 'kids_room') OR (k.term_group = 'surroundings' AND k.term_code = 'playground')))";

    /** `ceremony[]=free_ceremony`: a free ceremony indoors or outdoors (#79). */
    public const FREE_CEREMONY = "EXISTS (SELECT 1 FROM venue_terms f WHERE f.venue_id = v.id AND f.term_group = 'ceremony' AND f.term_code IN ('free_ceremony', 'free_ceremony_outdoor'))";

    /** `amenity[]=external_caterers` (#83): the catering values of Catering::allowsOwnCaterer(). */
    public const OWN_CATERER = "v.catering IN ('in_house_or_own', 'own_only')";

    /** The venue shows its prices: Package::showsPrices(), every package but free (D-035). */
    public const SHOWS_PRICES = "v.package <> 'free'";

    /** `WITH centre AS MATERIALIZED (…)` for a radius search, else ''. */
    public string $with;

    /** `venues v`, plus `CROSS JOIN centre c` for a radius search. */
    public string $from;

    /** The AND-joined predicates, starting with the published check. */
    public string $where;

    /** @var array<string, mixed> */
    public array $params;

    /** @var array<string, ArrayParameterType|ParameterType> */
    public array $types;

    public function __construct(SearchCriteria $criteria, string $defaultLocale)
    {
        $with = '';
        $from = 'venues v';
        $where = [
            "v.status = 'published'",
            'EXISTS (SELECT 1 FROM venue_translations vt WHERE vt.venue_id = v.id AND vt.locale = :default_locale)',
        ];
        $params = ['default_locale' => $defaultLocale];
        $types = [];

        if (null !== $criteria->canton) {
            $where[] = 'v.canton_code = :canton';
            $params['canton'] = $criteria->canton->value;
        }

        if (null !== $criteria->place) {
            $key = $criteria->isZipPlace() ? 'zip' : 'town';
            $params[$key] = $criteria->place;
            if (0 === $criteria->radius) {
                $where[] = $criteria->isZipPlace() ? 'v.zip = :zip' : 'v.town_id = :town';
            } else {
                $with = $criteria->isZipPlace()
                    ? 'WITH centre AS MATERIALIZED (SELECT ll_to_earth(t.lat, t.lng) AS e FROM town_zips tz JOIN towns t ON t.id = tz.town_id WHERE tz.zip = :zip ORDER BY t.population DESC, t.name LIMIT 1)'
                    : 'WITH centre AS MATERIALIZED (SELECT ll_to_earth(t.lat, t.lng) AS e FROM towns t WHERE t.id = :town)';
                $from = 'venues v CROSS JOIN centre c';
                $where[] = 'earth_box(c.e, :metres) @> ll_to_earth(v.lat, v.lng)';
                $where[] = 'earth_distance(c.e, ll_to_earth(v.lat, v.lng)) <= :metres';
                $params['metres'] = (float) (($criteria->radius ?? SearchCriteria::DEFAULT_RADIUS) * 1000);
            }
        }

        if (null !== $criteria->guests) {
            $where[] = 'v.capacity_max >= :guests_min';
            $params['guests_min'] = $criteria->guests->min();
            $types['guests_min'] = ParameterType::INTEGER;
            if (null !== ($max = $criteria->guests->max())) {
                $where[] = 'v.capacity_max <= :guests_max';
                $params['guests_max'] = $max;
                $types['guests_max'] = ParameterType::INTEGER;
            }
        }

        if ([] !== $criteria->regions) {
            $where[] = 'EXISTS (SELECT 1 FROM venue_regions vr JOIN regions r ON r.id = vr.region_id WHERE vr.venue_id = v.id AND r.slug IN (:regions))';
            $params['regions'] = $criteria->regions;
            $types['regions'] = ArrayParameterType::STRING;
        }
        if (null !== $criteria->capacityMin) {
            $where[] = 'v.capacity_max >= :capacity_min';
            $params['capacity_min'] = $criteria->capacityMin;
            $types['capacity_min'] = ParameterType::INTEGER;
        }

        foreach (SearchCriteria::PARAMS as $group) {
            $codes = $criteria->termCodes($group);
            if ([] === $codes) {
                continue;
            }
            if (TermGroup::Ceremony === $group && \in_array('free_ceremony', $codes, true)) {
                $where[] = self::FREE_CEREMONY;
                $codes = array_values(array_diff($codes, ['free_ceremony']));
                if ([] === $codes) {
                    continue;
                }
            }
            foreach (array_intersect($codes, SearchCriteria::ALIAS_CODES[$group->value] ?? []) as $alias) {
                $where[] = self::alias($group, $alias);
            }
            $codes = array_values(array_diff($codes, SearchCriteria::ALIAS_CODES[$group->value] ?? []));
            if ([] === $codes) {
                continue;
            }
            $g = $group->value;
            $params['g_'.$g] = $g;
            $params['c_'.$g] = $codes;
            $types['c_'.$g] = ArrayParameterType::STRING;
            if (TermGroup::Kind === $group) {
                $where[] = "(v.main_kind IN (:c_{$g}) OR EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = :g_{$g} AND x.term_code IN (:c_{$g})))";
            } elseif (\in_array($group, self::OR_GROUPS, true)) {
                $where[] = "EXISTS (SELECT 1 FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = :g_{$g} AND x.term_code IN (:c_{$g}))";
            } else {
                $where[] = "(SELECT count(*) FROM venue_terms x WHERE x.venue_id = v.id AND x.term_group = :g_{$g} AND x.term_code IN (:c_{$g})) = :n_{$g}";
                $params['n_'.$g] = \count($codes);
                $types['n_'.$g] = ParameterType::INTEGER;
            }
        }

        if ([] !== $criteria->prices) {
            $where[] = 'v.price_level IN (:prices) AND '.self::SHOWS_PRICES;
            $params['prices'] = array_map(static fn (PriceLevel $price): string => $price->value, $criteria->prices);
            $types['prices'] = ArrayParameterType::STRING;
        }
        if ($criteria->noCurfew) {
            $where[] = 'v.has_curfew = FALSE';
        }
        if ($criteria->party) {
            $where[] = self::PARTY;
        }
        if ($criteria->kids) {
            $where[] = self::KIDS;
        }
        if (null !== $criteria->menu) {
            $where[] = 'v.menu_from_rappen <= :menu_max AND '.self::SHOWS_PRICES;
            $params['menu_max'] = $criteria->menu * 100;
            $types['menu_max'] = ParameterType::INTEGER;
        }

        foreach ($criteria->access as $access) {
            $column = self::accessColumn($access);
            $where[] = "v.{$column} <= :km_{$access->value}";
            $params['km_'.$access->value] = $access->maxDistanceKm();
        }

        if (null !== $criteria->q) {
            $where[] = "(geo_fold_de(:q) <> '' AND (geo_search_key(v.name) LIKE '%' || geo_fold_de(:q) || '%' OR geo_search_key(v.name) LIKE '%' || geo_fold(:q) || '%'))";
            $params['q'] = $criteria->q;
        }

        $this->with = $with;
        $this->from = $from;
        $this->where = implode("\n  AND ", $where);
        $this->params = $params;
        $this->types = $types;
    }

    /**
     * The predicate on `v` of an alias code of SearchCriteria::ALIAS_CODES.
     *
     * @throws \InvalidArgumentException for a code that is no alias
     */
    public static function alias(TermGroup $group, string $code): string
    {
        return match ([$group, $code]) {
            [TermGroup::Amenity, 'external_caterers'] => self::OWN_CATERER,
            default => throw new \InvalidArgumentException(\sprintf('No alias "%s" in group "%s".', $code, $group->value)),
        };
    }

    /**
     * The venues column an Access filter compares with its threshold.
     */
    public static function accessColumn(Access $access): string
    {
        return match ($access) {
            Access::Station => 'distance_station_km',
            Access::Highway => 'distance_highway_km',
            Access::Airport => 'distance_airport_km',
        };
    }
}
