<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use Doctrine\DBAL\Connection;

/**
 * The authors of guides (#80) and Erfahrungsberichte (#22) on Cms's table `authors`, read by SQL
 * (S21). Only an author with a published article is public: AuthorController answers 404 for the others,
 * and `/ueber-uns` and the sitemap leave them out (published as GuideQuery means it).
 */
final class AuthorQuery
{
    /** Every published article's author and last change. */
    private const string PUBLISHED_ARTICLES = <<<'SQL'
        SELECT g.author_id, g.updated_at FROM guides g WHERE g.published_on IS NOT NULL AND g.published_on <= :today
        UNION ALL
        SELECT r.author_id, r.updated_at FROM expert_reports r WHERE r.published_on IS NOT NULL AND r.published_on <= :today
        SQL;

    public function __construct(private readonly Connection $connection)
    {
    }

    public function bySlug(string $slug): ?AuthorView
    {
        $row = $this->connection->fetchAssociative(
            'SELECT a.slug, a.name, a.role, a.bio, a.link_url, a.photo, a.updated_at, a.instagram FROM authors a WHERE a.slug = :slug',
            ['slug' => $slug],
        );
        if (false === $row) {
            return null;
        }

        return new AuthorView(
            self::string($row['slug']),
            self::string($row['name']),
            self::nullableString($row['role']),
            self::nullableString($row['bio']),
            self::nullableString($row['link_url']),
            AuthorPhoto::fromJson($row['photo']),
            new \DateTimeImmutable(self::string($row['updated_at'])),
            self::nullableString($row['instagram']),
        );
    }

    /**
     * The authors with at least one published guide or Erfahrungsbericht, by name, for `/ueber-uns`.
     *
     * @return list<AuthorSummary>
     */
    public function withPublishedArticles(\DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf('SELECT a.slug, a.name, a.role, a.photo FROM authors a WHERE a.id IN (SELECT p.author_id FROM (%s) p) ORDER BY a.name, a.slug', self::PUBLISHED_ARTICLES),
            ['today' => GuideQuery::date($today)],
        );

        return array_map(
            static fn (array $row): AuthorSummary => new AuthorSummary(
                self::string($row['slug']),
                self::string($row['name']),
                self::nullableString($row['role']),
                AuthorPhoto::fromJson($row['photo']),
            ),
            $rows,
        );
    }

    /**
     * The authors with a published article and their page's last change, for the sitemap, by slug:
     * the later of the author's `updated_at` and their newest published article's, because the page
     * lists those articles.
     *
     * @return list<array{slug: string, updatedAt: \DateTimeImmutable}>
     */
    public function sitemap(\DateTimeImmutable $today): array
    {
        $rows = $this->connection->fetchAllAssociative(
            \sprintf(
                <<<'SQL'
                    SELECT a.slug, GREATEST(a.updated_at, max(p.updated_at)) AS updated_at
                    FROM authors a
                    JOIN (%s) p ON p.author_id = a.id
                    GROUP BY a.id, a.slug, a.updated_at
                    ORDER BY a.slug
                    SQL,
                self::PUBLISHED_ARTICLES,
            ),
            ['today' => GuideQuery::date($today)],
        );

        return array_map(
            static fn (array $row): array => ['slug' => self::string($row['slug']), 'updatedAt' => new \DateTimeImmutable(self::string($row['updated_at']))],
            $rows,
        );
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
