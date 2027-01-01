<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Media\ValueObject\ImageVariants;
use App\Media\ValueObject\Picture;
use App\Search\ValueObject\NearbyPoint;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Translation\TranslationJoin;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenuePlace;
use Doctrine\DBAL\Connection;

/**
 * The near-me page's venues (#52): published ones with coordinates, on `ListingSql`'s published
 * predicate, so the page can never show a venue the listing would hide.
 *
 * - `within()`: those within RADIUS_KM of a point, nearest first (owner Q4 and D-016: distance only, no
 *   package order), `v.number` breaking ties between venues on one town-centre point.
 * - `all()`: every one in number order, for the whole-Switzerland map before a location (Q3).
 * - `matching()`: those a listing with these criteria shows, in number order, for a region page's map (GH-98).
 *
 * All are capped (refuse extreme input). ALL_CAP is above the about 950 venues the site holds since the
 * eventlokale listings; the HTML budget test covers 1,000 pins.
 *
 * `$premiumOnly` keeps the Premium venues only, before the cap (#91).
 */
final class NearbyVenuesQuery
{
    public const int RADIUS_KM = 30;
    public const int LIMIT = 100;
    public const int ALL_CAP = 1500;

    /**
     * The cover photo: the first gallery photo by position, the same rule as every card (S19).
     */
    private const string COVER = <<<'SQL'
        LEFT JOIN LATERAL (
            SELECT to_jsonb(vp) AS photo FROM venue_photos vp
            WHERE vp.venue_id = v.id AND vp.room_id IS NULL
            ORDER BY vp.position
            LIMIT 1
        ) ph ON TRUE
        SQL;

    private const string COLUMNS = 'v.number, v.name, t.slug, tw.name AS town_name, v.canton_code, t.region, v.lat, v.lng, v.package, ph.photo';

    public function __construct(
        private readonly Connection $connection,
        private readonly TranslationJoin $translationJoin,
        private readonly EnabledLocale $enabledLocale,
    ) {
    }

    /**
     * @return list<NearbyVenue>
     */
    public function within(NearbyPoint $point, string $locale, bool $premiumOnly = false): array
    {
        $published = new ListingSql(SearchCriteria::none(), $this->enabledLocale->default());
        $translation = $this->translationJoin->localized('venue_translations', 'venue_id', 'v.id', 't');
        $columns = self::COLUMNS;
        $cover = self::COVER;
        $package = $premiumOnly ? "AND v.package = 'premium'" : '';
        $limit = self::LIMIT;

        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                WITH centre AS MATERIALIZED (SELECT ll_to_earth(:lat, :lng) AS e)
                SELECT {$columns}, earth_distance(c.e, ll_to_earth(v.lat, v.lng)) AS distance_m
                FROM venues v CROSS JOIN centre c
                LEFT JOIN towns tw ON tw.id = v.town_id
                {$translation}
                {$cover}
                WHERE {$published->where} AND v.lat IS NOT NULL
                  {$package}
                  AND earth_box(c.e, :metres) @> ll_to_earth(v.lat, v.lng)
                  AND earth_distance(c.e, ll_to_earth(v.lat, v.lng)) <= :metres
                ORDER BY distance_m, v.number
                LIMIT {$limit}
                SQL,
            $published->params + $this->translationJoin->parameters($locale) + [
                'lat' => $point->lat,
                'lng' => $point->lng,
                'metres' => self::RADIUS_KM * 1000.0,
            ],
            $published->types,
        );

        return array_map(self::venue(...), $rows);
    }

    /**
     * @return list<NearbyVenue>
     */
    public function all(string $locale, bool $premiumOnly = false): array
    {
        return $this->matching(SearchCriteria::none(), $locale, $premiumOnly);
    }

    /**
     * @return list<NearbyVenue>
     */
    public function matching(SearchCriteria $criteria, string $locale, bool $premiumOnly = false): array
    {
        $filter = new ListingSql($criteria, $this->enabledLocale->default());
        $translation = $this->translationJoin->localized('venue_translations', 'venue_id', 'v.id', 't');
        $columns = self::COLUMNS;
        $cover = self::COVER;
        $package = $premiumOnly ? "AND v.package = 'premium'" : '';
        $limit = self::ALL_CAP;

        $rows = $this->connection->fetchAllAssociative(
            <<<SQL
                {$filter->with}
                SELECT {$columns}, NULL AS distance_m
                FROM {$filter->from}
                LEFT JOIN towns tw ON tw.id = v.town_id
                {$translation}
                {$cover}
                WHERE {$filter->where} AND v.lat IS NOT NULL
                  {$package}
                ORDER BY v.number
                LIMIT {$limit}
                SQL,
            $filter->params + $this->translationJoin->parameters($locale),
            $filter->types,
        );

        return array_map(self::venue(...), $rows);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function venue(array $row): NearbyVenue
    {
        \assert(\is_int($row['number']));
        \assert(\is_string($row['name']));
        \assert(\is_string($row['slug']));
        \assert(null === $row['town_name'] || \is_string($row['town_name']));
        \assert(null === $row['canton_code'] || \is_string($row['canton_code']));
        \assert(null === $row['region'] || \is_string($row['region']));
        \assert(is_numeric($row['lat']));
        \assert(is_numeric($row['lng']));
        \assert(null === $row['distance_m'] || is_numeric($row['distance_m']));
        \assert(\is_string($row['package']));
        \assert(null === $row['photo'] || \is_string($row['photo']));

        $package = Package::from($row['package']);

        return new NearbyVenue(
            $row['number'],
            $row['name'],
            $row['slug'],
            VenuePlace::of($row['town_name'], $row['canton_code'], $row['region']),
            (float) $row['lat'],
            (float) $row['lng'],
            null === $row['distance_m'] ? null : (float) $row['distance_m'] / 1000,
            $package,
            self::photo($row['number'], $package, $row['photo']),
        );
    }

    /**
     * The cover is shown whenever the package shows any photo (S19, `Package::photoLimit()`). Its
     * alt is empty: the popup names the venue in the same link (#73 D4).
     */
    private static function photo(int $number, Package $package, ?string $json): ?Picture
    {
        $limit = $package->photoLimit();
        if (null === $json || (null !== $limit && $limit < 1)) {
            return null;
        }
        $decoded = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        \assert(\is_array($decoded));
        $photo = CardPhoto::fromRow($number, $decoded, null);
        if (!$photo->hasVariants()) {
            return null;
        }
        \assert(null !== $photo->width && null !== $photo->height && null !== $photo->dominantColor && null !== $photo->variants);

        return new Picture($number, $photo->photoId, $photo->width, $photo->height, $photo->dominantColor, ImageVariants::fromArray($photo->variants), '');
    }
}
