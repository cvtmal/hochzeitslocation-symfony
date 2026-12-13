<?php

declare(strict_types=1);

namespace App\Cms\ReadModel;

use App\Shared\ValueObject\LandingPageType;
use Doctrine\DBAL\Connection;

/**
 * Every landing page with all it stores and its stale token (#75), for the text import. The
 * sections and FAQ come back with their keys in a fixed order (JSONB keeps its own), so they
 * compare equal to the lists a writer builds.
 */
final class LandingPageTextsQuery
{
    private const string SQL = <<<'SQL'
        SELECT p.id, p.slug, p.name, p.type, r.slug AS region_slug, p.criteria, pp.slug AS parent_slug, p.main_keyword,
               p.indexable, p.title, p.meta_description, p.h1, p.intro, p.sections, p.faq,
               EXTRACT(EPOCH FROM p.updated_at)::bigint AS loaded_at
        FROM landing_pages p
        LEFT JOIN regions r ON r.id = p.region_id
        LEFT JOIN landing_pages pp ON pp.id = p.parent_id
        ORDER BY p.slug
        SQL;

    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    /**
     * @return array<string, LandingPageTexts> keyed by slug
     */
    public function all(): array
    {
        $pages = [];
        foreach ($this->connection->fetchAllAssociative(self::SQL) as $row) {
            $page = self::view($row);
            $pages[$page->slug] = $page;
        }

        return $pages;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function view(array $row): LandingPageTexts
    {
        return new LandingPageTexts(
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
     * The items of `sections` or `faq` that hold both texts, in order (the handler stores no
     * other shape; chk_landing_pages_sections and _faq check only that they are arrays).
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
