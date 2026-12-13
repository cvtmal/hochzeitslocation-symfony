<?php

declare(strict_types=1);

namespace App\Venues\ReadModel;

use App\Geo\ValueObject\Canton;
use App\Media\ValueObject\ImageVariants;
use App\Media\ValueObject\Picture;
use App\Shared\Translation\EnabledLocale;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;

/**
 * The published venues of the sitemap and of `/llms.txt`, in the default locale. `lastmod` is the newest of the
 * venue, its translation and its photos, because a text edit does not touch `venues.updated_at`
 * and Google trusts `lastmod` only when it is accurate. It lives here rather than in Seo so that
 * Picture stays the one owner of the path format. It never joins `towns`, which are optional
 * data (#21).
 */
final class VenueSitemapQuery
{
    public const int PER_FILE = 1000;

    private const string PUBLISHED = <<<'SQL'
        FROM venues v
        JOIN venue_translations t ON t.venue_id = v.id AND t.locale = :default_locale
        LEFT JOIN LATERAL (
            SELECT max(p.updated_at) AS newest,
                jsonb_agg(
                    jsonb_build_object('id', p.id, 'in_room', p.room_id IS NOT NULL, 'width', p.width, 'height', p.height, 'dominant_color', p.dominant_color, 'variants', p.variants)
                    ORDER BY p.room_id NULLS FIRST, p.position
                ) AS photos
            FROM venue_photos p
            WHERE p.venue_id = v.id
        ) ph ON TRUE
        WHERE v.status = 'published'
        SQL;

    private const string LASTMOD = 'GREATEST(v.updated_at, t.updated_at, ph.newest)';

    public function __construct(
        private readonly Connection $connection,
        private readonly EnabledLocale $enabledLocale,
    ) {
    }

    /**
     * @return list<SitemapFile>
     */
    public function files(int $perFile = self::PER_FILE): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'WITH numbered AS (SELECT row_number() OVER (ORDER BY v.number) AS row_no, '.self::LASTMOD.' AS lastmod '.self::PUBLISHED.')
             SELECT (row_no - 1) / :per_file + 1 AS file, max(lastmod) AS lastmod
             FROM numbered
             GROUP BY file
             ORDER BY file',
            ['default_locale' => $this->enabledLocale->default(), 'per_file' => $perFile],
            ['per_file' => ParameterType::INTEGER],
        );

        return array_map(static function (array $row): SitemapFile {
            \assert(\is_int($row['file']));
            \assert(\is_string($row['lastmod']));

            return new SitemapFile($row['file'], new \DateTimeImmutable($row['lastmod']));
        }, $rows);
    }

    /**
     * @return list<SitemapVenue>
     */
    public function page(int $file, int $perFile = self::PER_FILE): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT v.number, t.slug, v.package, '.self::LASTMOD.' AS lastmod, ph.photos '.self::PUBLISHED.'
             ORDER BY v.number
             LIMIT :limit OFFSET :offset',
            ['default_locale' => $this->enabledLocale->default(), 'limit' => $perFile, 'offset' => ($file - 1) * $perFile],
            ['limit' => ParameterType::INTEGER, 'offset' => ParameterType::INTEGER],
        );

        return array_map(function (array $row): SitemapVenue {
            \assert(\is_int($row['number']));
            \assert(\is_string($row['slug']));
            \assert(\is_string($row['package']));
            \assert(\is_string($row['lastmod']));
            \assert(\is_string($row['photos']) || null === $row['photos']);

            return new SitemapVenue(
                $row['slug'],
                new \DateTimeImmutable($row['lastmod']),
                $this->imageUrls($row['number'], Package::from($row['package']), $row['photos']),
            );
        }, $rows);
    }

    /**
     * Every published venue for `/llms.txt`, on the sitemap's own definition of published, so the
     * two lists cannot drift apart. `PUBLISHED` ends in its WHERE, so the venues are a CTE and the
     * optional town joins it. Sorted by name with the default locale's collation.
     *
     * @return list<IndexedVenue>
     */
    public function index(): array
    {
        $defaultLocale = $this->enabledLocale->default();
        $rows = $this->connection->fetchAllAssociative(
            'WITH published AS (SELECT v.name, t.slug, v.zip, v.town_id, v.canton_code, v.capacity_max '.self::PUBLISHED.')
             SELECT p.name, p.slug, p.zip, tw.name AS town_name, p.canton_code, p.capacity_max
             FROM published p
             LEFT JOIN towns tw ON tw.id = p.town_id',
            ['default_locale' => $defaultLocale],
        );

        $venues = array_map(static function (array $row): IndexedVenue {
            \assert(\is_string($row['name']));
            \assert(\is_string($row['slug']));
            \assert(null === $row['zip'] || \is_string($row['zip']));
            \assert(null === $row['town_name'] || \is_string($row['town_name']));
            \assert(null === $row['canton_code'] || \is_string($row['canton_code']));
            \assert(\is_int($row['capacity_max']));

            return new IndexedVenue(
                $row['slug'],
                $row['name'],
                $row['zip'],
                $row['town_name'],
                null === $row['canton_code'] ? null : Canton::from($row['canton_code']),
                $row['capacity_max'],
            );
        }, $rows);

        $collator = new \Collator($defaultLocale);
        usort($venues, static fn (IndexedVenue $a, IndexedVenue $b): int => (int) $collator->compare($a->name, $b->name) ?: strcmp($a->slug, $b->slug));

        return $venues;
    }

    public function newestChange(): ?\DateTimeImmutable
    {
        $newest = $this->connection->fetchOne(
            'SELECT max('.self::LASTMOD.') '.self::PUBLISHED,
            ['default_locale' => $this->enabledLocale->default()],
        );

        return \is_string($newest) ? new \DateTimeImmutable($newest) : null;
    }

    /**
     * The images the profile shows (S19): venue-level photos up to the package's limit, in
     * position order, and room photos only when the package shows rooms.
     *
     * @return list<string>
     */
    private function imageUrls(int $number, Package $package, ?string $photos): array
    {
        if (null === $photos) {
            return [];
        }

        /** @var list<array{id: string, in_room: bool, width: int, height: int, dominant_color: string, variants: array<mixed>}> $all */
        $all = json_decode($photos, true, 8, \JSON_THROW_ON_ERROR);

        $venuePhotos = array_values(array_filter($all, static fn (array $photo): bool => !$photo['in_room']));
        $limit = $package->photoLimit();
        $rows = [
            ...(null === $limit ? $venuePhotos : \array_slice($venuePhotos, 0, $limit)),
            ...($package->showsRooms() ? array_values(array_filter($all, static fn (array $photo): bool => $photo['in_room'])) : []),
        ];

        return array_map(
            static fn (array $photo): string => new Picture(
                $number,
                $photo['id'],
                $photo['width'],
                $photo['height'],
                $photo['dominant_color'],
                ImageVariants::fromArray($photo['variants']),
                '',
            )->shareImage()->url,
            $rows,
        );
    }
}
