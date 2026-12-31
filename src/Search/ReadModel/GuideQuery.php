<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Venues\ValueObject\VideoLink;
use Doctrine\DBAL\Connection;

/**
 * The published guides (#80) on Cms's tables `guides` and `authors`, read by SQL (S21: Search
 * never uses Cms in PHP). Published means `published_on` is set and not after `$today`'s date in
 * Europe/Zurich, so a guide dated tomorrow appears at the next Zurich midnight (P2) and a draft
 * (no date) never. Newest `published_on` first, then `h1`.
 */
final class GuideQuery
{
    private const string TIMEZONE = 'Europe/Zurich';

    private const string SUMMARY_COLUMNS = 'g.slug, g.h1, g.meta_description, g.published_on, a.name AS author_name, a.slug AS author_slug';
    private const string VIEW_COLUMNS = <<<'SQL'
        g.slug, g.title, g.meta_description, g.h1, g.intro, g.body, g.criteria, g.list_heading, g.faq, g.updated_at,
        a.slug AS author_slug, a.name AS author_name, a.role AS author_role, a.photo AS author_photo,
        a.link_url AS author_link_url, g.video_url
        SQL;
    private const string VIEW_FROM = <<<'SQL'
        FROM guides g
        JOIN authors a ON a.id = g.author_id
        SQL;
    private const string PUBLISHED = 'g.published_on IS NOT NULL AND g.published_on <= :today';
    private const string ORDER = 'ORDER BY g.published_on DESC, g.h1, g.slug';

    public function __construct(private readonly Connection $connection)
    {
    }

    /**
     * @param int|null $limit the newest so many, null for every guide
     *
     * @return list<GuideSummary>
     */
    public function published(\DateTimeImmutable $today, ?int $limit = null): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT %s FROM guides g JOIN authors a ON a.id = g.author_id WHERE %s %s LIMIT :limit', self::SUMMARY_COLUMNS, self::PUBLISHED, self::ORDER),
            ['today' => self::date($today), 'limit' => $limit],
        );

        return array_map(self::summary(...), $rows);
    }

    public function bySlug(string $slug, \DateTimeImmutable $today): ?GuideView
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT %s, g.published_on %s WHERE g.slug = :slug AND %s', self::VIEW_COLUMNS, self::VIEW_FROM, self::PUBLISHED),
            ['slug' => $slug, 'today' => self::date($today)],
        );

        return false === $row ? null : self::view($row);
    }

    /**
     * For the staff preview only: ignores the publication date, and a draft gets `$today`'s date
     * in Europe/Zurich. `$id` must be a UUID, which the route requirement guarantees.
     */
    public function byId(string $id, \DateTimeImmutable $today): ?GuideView
    {
        $row = $this->connection->fetchAssociative(
            \sprintf('SELECT %s, COALESCE(g.published_on, CAST(:today AS DATE)) AS published_on %s WHERE g.id = :id', self::VIEW_COLUMNS, self::VIEW_FROM),
            ['id' => $id, 'today' => self::date($today)],
        );

        return false === $row ? null : self::view($row);
    }

    /**
     * The published guides of one author, for their page.
     *
     * @return list<GuideSummary>
     */
    public function byAuthor(string $authorSlug, \DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT %s FROM guides g JOIN authors a ON a.id = g.author_id WHERE a.slug = :author AND %s %s', self::SUMMARY_COLUMNS, self::PUBLISHED, self::ORDER),
            ['author' => $authorSlug, 'today' => self::date($today)],
        );

        return array_map(self::summary(...), $rows);
    }

    /**
     * Every published guide's slug and last change, for the sitemap (#66's SitemapSource), by slug.
     *
     * @return list<array{slug: string, updatedAt: \DateTimeImmutable}>
     */
    public function sitemap(\DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT g.slug, g.updated_at FROM guides g WHERE %s ORDER BY g.slug', self::PUBLISHED),
            ['today' => self::date($today)],
        );

        return array_map(
            static fn (array $row): array => ['slug' => self::string($row['slug']), 'updatedAt' => new \DateTimeImmutable(self::string($row['updated_at']))],
            $rows,
        );
    }

    /**
     * `$today`'s date in Europe/Zurich, as `published_on` is compared with it.
     */
    public static function date(\DateTimeImmutable $today): string
    {
        return $today->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function view(array $row): GuideView
    {
        return new GuideView(
            self::string($row['slug']),
            self::nullableString($row['title']),
            self::nullableString($row['meta_description']),
            self::string($row['h1']),
            self::nullableString($row['intro']),
            self::string($row['body']),
            self::criteria(self::json($row['criteria'])),
            self::nullableString($row['list_heading']),
            self::faq(self::json($row['faq'])),
            self::day($row['published_on']),
            new \DateTimeImmutable(self::string($row['updated_at'])),
            new AuthorSummary(
                self::string($row['author_slug']),
                self::string($row['author_name']),
                self::nullableString($row['author_role']),
                AuthorPhoto::fromJson($row['author_photo']),
                self::nullableString($row['author_link_url']),
            ),
            VideoLink::fromInput(self::nullableString($row['video_url'])),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function summary(array $row): GuideSummary
    {
        return new GuideSummary(
            self::string($row['slug']),
            self::string($row['h1']),
            self::nullableString($row['meta_description']),
            self::day($row['published_on']),
            self::string($row['author_name']),
            self::string($row['author_slug']),
        );
    }

    /**
     * A DATE column as midnight in Europe/Zurich.
     */
    private static function day(mixed $value): \DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', self::string($value), new \DateTimeZone(self::TIMEZONE));
        \assert(false !== $day);

        return $day;
    }

    private static function string(mixed $value): string
    {
        return \is_scalar($value) ? (string) $value : '';
    }

    private static function nullableString(mixed $value): ?string
    {
        return \is_string($value) ? $value : null;
    }

    /**
     * @return array<mixed> the decoded JSONB value, empty when it is no object or list
     */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true, flags: \JSON_THROW_ON_ERROR) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * The stored query; a value that is neither a text nor a list of texts is left out (the
     * CHECK guards only that it is an object, SaveGuideHandler the rest). As LandingPageQuery.
     *
     * @param array<mixed> $stored
     *
     * @return array<string, string|list<string>>
     */
    private static function criteria(array $stored): array
    {
        $criteria = [];
        foreach ($stored as $parameter => $value) {
            if (!\is_string($parameter)) {
                continue;
            }
            if (\is_string($value)) {
                $criteria[$parameter] = $value;
            } elseif (\is_array($value) && array_is_list($value) && $value === array_filter($value, \is_string(...))) {
                $criteria[$parameter] = $value;
            }
        }

        return $criteria;
    }

    /**
     * The FAQ items that hold both texts, in order. As LandingPageQuery.
     *
     * @param array<mixed> $items
     *
     * @return list<array{question: string, answer: string}>
     */
    private static function faq(array $items): array
    {
        $faq = [];
        foreach ($items as $item) {
            if (\is_array($item) && \is_string($item['question'] ?? null) && \is_string($item['answer'] ?? null)) {
                $faq[] = ['question' => $item['question'], 'answer' => $item['answer']];
            }
        }

        return $faq;
    }
}
