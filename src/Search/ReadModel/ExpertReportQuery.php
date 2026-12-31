<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Venues\ValueObject\VideoLink;
use Doctrine\DBAL\Connection;

/**
 * The published Erfahrungsberichte (#22) on Cms's tables `expert_reports` and `authors`, read by
 * SQL (S21: Search never uses Cms in PHP). Published means what it means for a guide:
 * `published_on` is set and not after `$today`'s date in Europe/Zurich (GuideQuery::date()).
 * Newest `published_on` first, then `h1`.
 */
final class ExpertReportQuery
{
    /**
     * «Von Profis empfohlen» of the venue `v` in a card query: true while at least one of its
     * reports is published. Derived, nothing is stored. Bind `:today` with GuideQuery::date().
     * VenueDetailQuery repeats it for the profile, because Venues may not use Search (S2).
     */
    public const string VENUE_IS_RECOMMENDED = 'EXISTS (SELECT 1 FROM expert_reports r WHERE r.venue_id = v.id AND '.self::PUBLISHED.')';
    private const string SUMMARY = <<<'SQL'
        SELECT r.slug, r.h1, r.meta_description, r.published_on, r.cover, a.name AS author_name, a.role AS author_role
        FROM expert_reports r
        JOIN authors a ON a.id = r.author_id
        SQL;
    private const string VIEW_COLUMNS = <<<'SQL'
        r.slug, r.title, r.meta_description, r.h1, r.intro, r.body, r.video_url, r.cover, v.number AS venue_number,
        r.updated_at, a.slug AS author_slug, a.name AS author_name, a.role AS author_role, a.photo AS author_photo,
        a.link_url AS author_link_url
        SQL;
    private const string VIEW_FROM = <<<'SQL'
        FROM expert_reports r
        JOIN venues v ON v.id = r.venue_id
        JOIN authors a ON a.id = r.author_id
        SQL;
    private const string PUBLISHED = 'r.published_on IS NOT NULL AND r.published_on <= :today';
    private const string ORDER = 'ORDER BY r.published_on DESC, r.h1, r.slug';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @return list<ExpertReportSummary>
     */
    public function published(\DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('%s WHERE %s %s', self::SUMMARY, self::PUBLISHED, self::ORDER),
            ['today' => GuideQuery::date($today)],
        );

        return array_map(self::summary(...), $rows);
    }

    /**
     * The published reports of one author, for their page.
     *
     * @return list<ExpertReportSummary>
     */
    public function byAuthor(string $authorSlug, \DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('%s WHERE a.slug = :author AND %s %s', self::SUMMARY, self::PUBLISHED, self::ORDER),
            ['author' => $authorSlug, 'today' => GuideQuery::date($today)],
        );

        return array_map(self::summary(...), $rows);
    }

    /**
     * The published reports about one venue, for the section «Das sagen Hochzeitsprofis» of its
     * profile. The venue itself may be unpublished (the previews).
     *
     * @return list<VenueExpertReport>
     */
    public function forVenue(int $number, \DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf(
                <<<'SQL'
                    SELECT r.slug, r.h1, r.quote, r.cover, r.video_url IS NOT NULL AS has_video, a.name AS author_name, a.role AS author_role
                    FROM expert_reports r
                    JOIN venues v ON v.id = r.venue_id
                    JOIN authors a ON a.id = r.author_id
                    WHERE v.number = :number AND %s
                    %s
                    SQL,
                self::PUBLISHED,
                self::ORDER,
            ),
            ['number' => $number, 'today' => GuideQuery::date($today)],
        );

        return array_map(
            static fn (array $row): VenueExpertReport => new VenueExpertReport(
                self::string($row['slug']),
                self::string($row['h1']),
                self::nullableString($row['quote']),
                ArticleImage::fromJson($row['cover']),
                true === $row['has_video'],
                self::string($row['author_name']),
                self::nullableString($row['author_role']),
            ),
            $rows,
        );
    }

    public function bySlug(string $slug, \DateTimeImmutable $today): ?ExpertReportView
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT %s, r.published_on %s WHERE r.slug = :slug AND %s', self::VIEW_COLUMNS, self::VIEW_FROM, self::PUBLISHED),
            ['slug' => $slug, 'today' => GuideQuery::date($today)],
        );

        return false === $row ? null : self::view($row);
    }

    /**
     * For the staff preview only: ignores the publication date, and a draft gets `$today`'s date
     * in Europe/Zurich. `$id` must be a UUID, which the route requirement guarantees.
     */
    public function byId(string $id, \DateTimeImmutable $today): ?ExpertReportView
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT %s, COALESCE(r.published_on, CAST(:today AS DATE)) AS published_on %s WHERE r.id = :id', self::VIEW_COLUMNS, self::VIEW_FROM),
            ['id' => $id, 'today' => GuideQuery::date($today)],
        );

        return false === $row ? null : self::view($row);
    }

    /**
     * Every published report's slug and last change, for the sitemap, by slug.
     *
     * @return list<array{slug: string, updatedAt: \DateTimeImmutable}>
     */
    public function sitemap(\DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT r.slug, r.updated_at FROM expert_reports r WHERE %s ORDER BY r.slug', self::PUBLISHED),
            ['today' => GuideQuery::date($today)],
        );

        return array_map(
            static fn (array $row): array => ['slug' => self::string($row['slug']), 'updatedAt' => new \DateTimeImmutable(self::string($row['updated_at']))],
            $rows,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function view(array $row): ExpertReportView
    {
        return new ExpertReportView(
            self::string($row['slug']),
            self::nullableString($row['title']),
            self::nullableString($row['meta_description']),
            self::string($row['h1']),
            self::nullableString($row['intro']),
            self::string($row['body']),
            VideoLink::fromInput(self::nullableString($row['video_url'])),
            ArticleImage::fromJson($row['cover']),
            (int) self::string($row['venue_number']),
            self::day($row['published_on']),
            new \DateTimeImmutable(self::string($row['updated_at'])),
            new AuthorSummary(
                self::string($row['author_slug']),
                self::string($row['author_name']),
                self::nullableString($row['author_role']),
                AuthorPhoto::fromJson($row['author_photo']),
                self::nullableString($row['author_link_url']),
            ),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function summary(array $row): ExpertReportSummary
    {
        return new ExpertReportSummary(
            self::string($row['slug']),
            self::string($row['h1']),
            self::nullableString($row['meta_description']),
            self::day($row['published_on']),
            self::string($row['author_name']),
            self::nullableString($row['author_role']),
            ArticleImage::fromJson($row['cover']),
        );
    }

    /**
     * A DATE column as midnight in Europe/Zurich.
     */
    private static function day(mixed $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable(self::string($value).' 00:00:00', new \DateTimeZone('Europe/Zurich'));
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function nullableString(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }
}
