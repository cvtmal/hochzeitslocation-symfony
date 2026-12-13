<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Shared\ValueObject\LandingPageType;
use Doctrine\DBAL\Connection;
use Symfony\Component\Uid\Uuid;

/**
 * The back office's landing pages (#76): the list, one page for the editor with its stale
 * token, and the page of a region. Its own read model, apart from #75's
 * LandingPageTextsQuery, so the import and the editor never share a file (P3). Sections and
 * FAQ come back with their keys in a fixed order, as the handler stores them.
 */
final class LandingPageEditQuery
{
    /** Region pages first, then kind, modifier and combination pages: the enum's order. */
    private const string LIST_SQL = <<<'SQL'
        SELECT id, slug, name, type, indexable, updated_at
        FROM landing_pages
        ORDER BY CASE type WHEN 'region' THEN 1 WHEN 'kind' THEN 2 WHEN 'modifier' THEN 3 ELSE 4 END, slug
        SQL;

    private const string EDIT_SQL = <<<'SQL'
        SELECT p.id, p.slug, p.name, p.type, r.slug AS region_slug, p.criteria, pp.slug AS parent_slug, p.main_keyword,
               p.indexable, p.title, p.meta_description, p.h1, p.intro, p.sections, p.faq,
               EXTRACT(EPOCH FROM p.updated_at)::bigint AS loaded_at
        FROM landing_pages p
        LEFT JOIN regions r ON r.id = p.region_id
        LEFT JOIN landing_pages pp ON pp.id = p.parent_id
        WHERE p.id = :id
        SQL;

    private const string REGION_PAGE_SQL = <<<'SQL'
        SELECT p.id
        FROM landing_pages p
        JOIN regions r ON r.id = p.region_id
        WHERE p.type = 'region' AND r.slug = :slug
        SQL;

    /** The parent region's page is the new page's parent in the breadcrumb. */
    private const string NEW_REGION_PAGE_SQL = <<<'SQL'
        SELECT r.slug, r.name,
               (SELECT pp.slug FROM landing_pages pp WHERE pp.type = 'region' AND pp.region_id = r.parent_id ORDER BY pp.slug LIMIT 1) AS parent_slug
        FROM regions r
        WHERE r.slug = :slug
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return list<LandingPageRow>
     */
    public function list(): array
    {
        return array_map(
            static fn (array $row): LandingPageRow => new LandingPageRow(
                self::string($row['id']),
                self::string($row['slug']),
                self::string($row['name']),
                LandingPageType::from(self::string($row['type'])),
                (bool) $row['indexable'],
                new \DateTimeImmutable(self::string($row['updated_at'])),
            ),
            $this->connection->fetchAllAssociative(self::LIST_SQL),
        );
    }

    /**
     * Null for an unknown id, and for one that is no UUID (Postgres would refuse it).
     */
    public function byId(string $id): ?LandingPageEdit
    {
        if (!Uuid::isValid($id)) {
            return null;
        }
        $row = $this->connection->fetchAssociative(self::EDIT_SQL, ['id' => $id]);

        return false === $row ? null : self::edit($row);
    }

    /**
     * The id of the region page of a region (`regions.slug`), null when it has none.
     */
    public function pageOfRegion(string $regionSlug): ?string
    {
        $id = $this->connection->fetchOne(self::REGION_PAGE_SQL, ['slug' => $regionSlug]);

        return \is_string($id) ? $id : null;
    }

    /**
     * What a new region page starts from (#76): the region's slug and name, and the page of its
     * parent region; null for an unknown region.
     */
    public function newRegionPage(string $regionSlug): ?NewRegionPage
    {
        $row = $this->connection->fetchAssociative(self::NEW_REGION_PAGE_SQL, ['slug' => $regionSlug]);

        return false === $row ? null : new NewRegionPage(
            self::string($row['slug']),
            self::string($row['name']),
            self::nullableString($row['parent_slug']),
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function edit(array $row): LandingPageEdit
    {
        return new LandingPageEdit(
            self::string($row['id']),
            self::string($row['slug']),
            self::string($row['name']),
            LandingPageType::from(self::string($row['type'])),
            self::nullableString($row['region_slug']),
            self::json($row['criteria']),
            self::nullableString($row['parent_slug']),
            self::nullableString($row['main_keyword']),
            (bool) $row['indexable'],
            self::nullableString($row['title']),
            self::nullableString($row['meta_description']),
            self::nullableString($row['h1']),
            self::nullableString($row['intro']),
            array_map(
                static fn (array $pair): array => ['heading' => $pair[0], 'body' => $pair[1]],
                self::pairs(self::json($row['sections']), 'heading', 'body'),
            ),
            array_map(
                static fn (array $pair): array => ['question' => $pair[0], 'answer' => $pair[1]],
                self::pairs(self::json($row['faq']), 'question', 'answer'),
            ),
            self::string($row['loaded_at']),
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

    /**
     * @return array<mixed> the decoded JSONB value, empty when it is no object or list
     */
    private static function json(mixed $value): array
    {
        $decoded = \is_string($value) ? json_decode($value, true, flags: \JSON_THROW_ON_ERROR) : null;

        return \is_array($decoded) ? $decoded : [];
    }

    /**
     * The items of `sections` or `faq` that hold both texts, in order.
     *
     * @param array<mixed> $items
     *
     * @return list<array{string, string}>
     */
    private static function pairs(array $items, string $first, string $second): array
    {
        $pairs = [];
        foreach ($items as $item) {
            if (\is_array($item) && \is_string($item[$first] ?? null) && \is_string($item[$second] ?? null)) {
                $pairs[] = [$item[$first], $item[$second]];
            }
        }

        return $pairs;
    }
}
