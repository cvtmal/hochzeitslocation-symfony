<?php

declare(strict_types=1);

namespace App\Search\ReadModel;

use App\Shared\Translation\EnabledLocale;
use App\Shared\ValueObject\LandingPageType;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Reads `landing_pages` (#66) for the public pages: one page or several by slug (or, #76, the current
 * slug of a former one), the regions'
 * pages, every page, the pages one page links to, and the indexable pages with their venue
 * count for the sitemap and `/llms.txt`. Each method is one statement, except `indexable()`
 * (one aggregate per page). The table is the Cms module's.
 * `regions()` also refreshes the footer's cached list (LandingFooter), so a saved page reaches
 * the footer with the next page that asks for the regions (the home page).
 */
final class LandingPageQuery
{
    private const string COLUMNS = <<<'SQL'
        l.id, l.slug, l.name, l.type, r.slug AS region_slug, l.criteria, p.slug AS parent_slug, l.indexable,
        l.title, l.meta_description, l.h1, l.intro, l.sections, l.faq, l.updated_at
        SQL;

    private const string JOINS = <<<'SQL'
        LEFT JOIN regions r ON r.id = l.region_id
        LEFT JOIN landing_pages p ON p.id = l.parent_id
        SQL;

    public function __construct(
        private readonly Connection $connection,
        private readonly LandingFooter $footer,
        private readonly KnownTermsQuery $knownTerms,
        private readonly EnabledLocale $enabledLocale,
    ) {
    }

    public function bySlug(string $slug): ?LandingPageView
    {
        $row = $this->connection->fetchAssociative(
            'SELECT '.self::COLUMNS.' FROM landing_pages l '.self::JOINS.' WHERE l.slug = :slug',
            ['slug' => $slug],
        );

        return false === $row ? null : self::view($row);
    }

    /**
     * The pages with these slugs, in the given order; an unknown slug is left out.
     *
     * @param list<string> $slugs
     *
     * @return list<LandingPageView>
     */
    public function bySlugs(array $slugs): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM landing_pages l '.self::JOINS.' WHERE l.slug IN (:slugs)',
            ['slugs' => $slugs],
            ['slugs' => ArrayParameterType::STRING],
        );

        $pages = array_map(self::view(...), $rows);
        $position = array_flip($slugs);
        usort($pages, static fn (LandingPageView $a, LandingPageView $b): int => $position[$a->slug] <=> $position[$b->slug]);

        return $pages;
    }

    /**
     * The current slug of the page that once had this slug (`landing_page_slug_history`, #76),
     * null when no page had it. For the 301 of an old address; ask bySlug() first.
     */
    public function currentSlugFor(string $slug): ?string
    {
        $current = $this->connection->fetchOne(
            'SELECT p.slug FROM landing_page_slug_history h JOIN landing_pages p ON p.id = h.landing_page_id WHERE h.slug = :slug',
            ['slug' => $slug],
        );

        return \is_string($current) ? $current : null;
    }

    /**
     * The regions' own pages, by name: every hub region's, and an area's as soon as it has a published venue. Stores
     * the hubs for the footer.
     *
     * @return list<LandingPageView>
     */
    public function regions(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.", r.type = 'hub' AS hub FROM landing_pages l ".self::JOINS.<<<'SQL'

                WHERE l.type = 'region' AND (r.type = 'hub' OR EXISTS (
                    SELECT 1 FROM venue_regions vr JOIN venues v ON v.id = vr.venue_id
                    WHERE vr.region_id = r.id AND v.status = 'published'
                ))
                ORDER BY l.name, l.slug
                SQL,
        );

        $this->footer->store(array_map(self::view(...), array_values(array_filter($rows, static fn (array $row): bool => (bool) $row['hub']))));

        return array_map(self::view(...), $rows);
    }

    /**
     * @return list<LandingPageView> by slug
     */
    public function all(): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT '.self::COLUMNS.' FROM landing_pages l '.self::JOINS.' ORDER BY l.slug',
        );

        return array_map(self::view(...), $rows);
    }

    /**
     * The pages that may be indexed (D10, P8): `indexable` and at least `$minVenues` published
     * venues in their selection, counted by the listing's own filter (ListingSql), so the count
     * matches the cards the page shows. `lastmod` is the later of the page's `updated_at` and the
     * newest change among its venues (venue, its default-locale translation, its photos: the
     * column `VenueSitemapQuery::newestChange()` reads). One aggregate per indexable page; the
     * callers (sitemap, `/llms.txt`) are cached for a day. By slug.
     *
     * @return list<array{page: LandingPageView, count: int, lastmod: \DateTimeImmutable}>
     */
    public function indexable(int $minVenues): array
    {
        $known = $this->knownTerms->all();
        $indexable = [];
        foreach ($this->all() as $page) {
            if (!$page->indexable) {
                continue;
            }

            /** @var InputBag<string> $selection a query of `/locations` (texts and lists of texts), as the request's would be */
            $selection = new InputBag($page->selection());
            $filter = new ListingSql(SearchCriteria::fromQuery($selection, $known), $this->enabledLocale->default());
            $row = $this->connection->fetchAssociative(
                <<<SQL
                    {$filter->with}
                    SELECT count(*) AS venues, max(GREATEST(v.updated_at, tr.updated_at, ph.newest)) AS newest
                    FROM {$filter->from}
                    JOIN venue_translations tr ON tr.venue_id = v.id AND tr.locale = :default_locale
                    LEFT JOIN LATERAL (SELECT max(p.updated_at) AS newest FROM venue_photos p WHERE p.venue_id = v.id) ph ON TRUE
                    WHERE {$filter->where}
                    SQL,
                $filter->params,
                $filter->types,
            );
            \assert(false !== $row);

            $count = (int) $row['venues'];
            if ($count < $minVenues) {
                continue;
            }

            $lastmod = $page->updatedAt;
            if (\is_string($row['newest'])) {
                $lastmod = max($lastmod, new \DateTimeImmutable($row['newest']));
            }
            $indexable[] = ['page' => $page, 'count' => $count, 'lastmod' => $lastmod];
        }

        return $indexable;
    }

    /**
     * The pages a page links to, from `parent_id`, the types and the hub regions' rules, each list
     * by name:
     * - `parent`: the page above it, and `breadcrumb`: its parents from the top down, two at
     *   most, without the page itself;
     * - `children`: the pages below it; `siblings`: the other pages below its parent and, for a
     *   hub region's page, the hubs whose rule shares a canton with it (#93);
     * - `kinds`: for a region or a combination page the kind pages (for a combination also
     *   the page named by its second slug segment), for a kind or a modifier page the hub
     *   regions' pages.
     *
     * @return array{breadcrumb: list<LandingPageView>, children: list<LandingPageView>, siblings: list<LandingPageView>, parent: ?LandingPageView, kinds: list<LandingPageView>}
     */
    public function related(LandingPageView $page): array
    {
        $sql = <<<'SQL'
            WITH page AS (
                SELECT id, parent_id, region_id, type, slug FROM landing_pages WHERE id = :id
            ), linked AS (
                SELECT 'parent' AS role, up.id
                FROM page JOIN landing_pages up ON up.id = page.parent_id
                UNION ALL
                SELECT 'grandparent', top.id
                FROM page JOIN landing_pages up ON up.id = page.parent_id JOIN landing_pages top ON top.id = up.parent_id
                UNION ALL
                SELECT 'child', down.id
                FROM page JOIN landing_pages down ON down.parent_id = page.id
                UNION ALL
                SELECT 'sibling', beside.id
                FROM page JOIN landing_pages beside ON beside.parent_id = page.parent_id AND beside.id <> page.id
                UNION ALL
                SELECT 'sibling', near_page.id
                FROM page
                JOIN regions own ON own.id = page.region_id AND own.type = 'hub' AND page.type = 'region'
                JOIN regions near ON near.type = 'hub' AND near.id <> own.id
                JOIN landing_pages near_page ON near_page.region_id = near.id AND near_page.type = 'region'
                WHERE EXISTS (
                    SELECT 1 FROM jsonb_array_elements(own.rule -> 'cantons') AS c (code)
                    WHERE near.rule -> 'cantons' @> c.code
                )
                UNION ALL
                SELECT 'kind', kind.id
                FROM page JOIN landing_pages kind ON kind.id <> page.id AND (
                    (page.type IN ('region', 'combo') AND kind.type = 'kind')
                    OR (page.type = 'combo' AND kind.slug = split_part(page.slug, '/', 2))
                )
                UNION ALL
                SELECT 'kind', hub.id
                FROM page JOIN landing_pages hub ON page.type IN ('kind', 'modifier') AND hub.type = 'region'
                JOIN regions hub_region ON hub_region.id = hub.region_id AND hub_region.type = 'hub'
            )
            SELECT linked.role, %s
            FROM linked JOIN landing_pages l ON l.id = linked.id
            %s
            ORDER BY l.name, l.slug
            SQL;

        $rows = $this->connection->fetchAllAssociative(\sprintf($sql, self::COLUMNS, self::JOINS), ['id' => $page->id]);

        $related = ['breadcrumb' => [], 'children' => [], 'siblings' => [], 'parent' => null, 'kinds' => []];
        $grandparent = null;
        foreach ($rows as $row) {
            $view = self::view($row);
            match ($row['role']) {
                'parent' => $related['parent'] = $view,
                'grandparent' => $grandparent = $view,
                'child' => $related['children'][] = $view,
                'sibling' => $related['siblings'][] = $view,
                default => $related['kinds'][] = $view,
            };
        }
        $related['breadcrumb'] = array_values(array_filter([$grandparent, $related['parent']]));

        return $related;
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function view(array $row): LandingPageView
    {
        return new LandingPageView(
            self::string($row['id']),
            self::string($row['slug']),
            self::string($row['name']),
            LandingPageType::from(self::string($row['type'])),
            self::nullableString($row['region_slug']),
            self::criteria(self::json($row['criteria'])),
            self::nullableString($row['parent_slug']),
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
            new \DateTimeImmutable(self::string($row['updated_at'])),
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
     * The stored query; a value that is neither a text nor a list of texts is left out (no
     * CHECK guards the shape, SaveLandingPageHandler does).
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
