<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Geo\ValueObject\Canton;
use App\Search\ReadModel\LandingFooter;
use App\Search\ReadModel\LandingPageQuery;
use App\Search\ReadModel\LandingPageView;
use App\Shared\ValueObject\LandingPageType;
use App\Tests\Support\Search\LandingFixtures;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * LandingPageQuery against the 53 seeded pages (#66), in a transaction that tearDown rolls
 * back because some cases add a page or venues. Every method but `indexable()` must cost one statement.
 */
final class LandingPageQueryTest extends KernelTestCase
{
    use Factories;
    use LandingFixtures;

    private const array HUBS = ['aargau', 'basel', 'bern', 'graubuenden', 'liechtenstein', 'ostschweiz', 'tessin', 'vierwaldstaettersee', 'wallis', 'zentralschweiz', 'zuerich'];
    private const array KINDS = ['am-see', 'bauernhof-scheune', 'im-freien', 'hochzeitssaal', 'mit-uebernachtung', 'berge', 'restaurant', 'schiff', 'schloss', 'villa', 'weingut'];

    private Connection $connection;
    private LandingPageQuery $query;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $query = self::getContainer()->get(LandingPageQuery::class);
        self::assertInstanceOf(LandingPageQuery::class, $query);
        $this->query = $query;
    }

    protected function tearDown(): void
    {
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        parent::tearDown();
    }

    public function test_a_region_page_has_its_parent_and_selects_its_region(): void
    {
        $statements = $this->statements();

        $page = $this->query->bySlug('luzern');

        self::assertCount(1, $statements->getData()['default'] ?? []);
        self::assertInstanceOf(LandingPageView::class, $page);
        self::assertSame($this->connection->fetchOne("SELECT id FROM landing_pages WHERE slug = 'luzern'"), $page->id);
        self::assertSame('luzern', $page->slug);
        self::assertSame('Luzern', $page->name);
        self::assertSame(LandingPageType::Region, $page->type);
        self::assertSame('luzern', $page->regionSlug);
        self::assertSame([], $page->criteria);
        self::assertSame('vierwaldstaettersee', $page->parentSlug);
        self::assertTrue($page->indexable);
        self::assertNull($page->title);
        self::assertNull($page->metaDescription);
        self::assertNull($page->h1);
        self::assertNull($page->intro);
        self::assertSame([], $page->sections);
        self::assertSame([], $page->faq);
        self::assertSame(['region' => 'luzern'], $page->selection());

        $updatedAt = $this->connection->fetchOne("SELECT extract(epoch FROM updated_at)::int FROM landing_pages WHERE slug = 'luzern'");
        self::assertSame($updatedAt, $page->updatedAt->getTimestamp());
    }

    public function test_the_combination_selects_kind_capacity_and_region(): void
    {
        $page = $this->query->bySlug('zuerich/hochzeitssaal');

        self::assertInstanceOf(LandingPageView::class, $page);
        self::assertSame(LandingPageType::Combo, $page->type);
        self::assertSame('zuerich', $page->regionSlug);
        self::assertSame('zuerich', $page->parentSlug);
        self::assertSame(['capacity_min' => '80', 'kind' => ['hall']], self::sorted($page->criteria));
        self::assertSame(['capacity_min' => '80', 'kind' => ['hall'], 'region' => 'zuerich'], self::sorted($page->selection()));
    }

    public function test_a_kind_and_a_modifier_page_select_their_criteria_alone(): void
    {
        $kind = $this->query->bySlug('hochzeitssaal');
        $modifier = $this->query->bySlug('kleine-hochzeit');

        self::assertInstanceOf(LandingPageView::class, $kind);
        self::assertSame(LandingPageType::Kind, $kind->type);
        self::assertNull($kind->regionSlug);
        self::assertNull($kind->parentSlug);
        self::assertSame(['capacity_min' => '80', 'kind' => ['hall']], self::sorted($kind->selection()));

        self::assertInstanceOf(LandingPageView::class, $modifier);
        self::assertSame(LandingPageType::Modifier, $modifier->type);
        self::assertSame(['guests' => '50'], $modifier->selection());
    }

    public function test_an_unknown_slug_is_null(): void
    {
        $statements = $this->statements();

        self::assertNull($this->query->bySlug('gibt-es-nicht'));
        self::assertNull($this->query->bySlug('Luzern'));
        self::assertNull($this->query->bySlug('zuerich/schloss'));
        self::assertCount(3, $statements->getData()['default'] ?? []);
    }

    public function test_a_former_slug_names_the_pages_current_slug(): void
    {
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO landing_page_slug_history (id, landing_page_id, slug)
            SELECT gen_random_uuid(), id, 'burgen-und-schloesser' FROM landing_pages WHERE slug = 'schloss'
            SQL);
        $statements = $this->statements();

        self::assertSame('schloss', $this->query->currentSlugFor('burgen-und-schloesser'));
        self::assertNull($this->query->currentSlugFor('schloss'));
        self::assertNull($this->query->currentSlugFor('gibt-es-nicht'));
        self::assertCount(3, $statements->getData()['default'] ?? []);
    }

    public function test_the_region_of_the_page_wins_over_a_stored_region_parameter(): void
    {
        $this->addCombo('bern/hochzeitssaal', 'bern', '{"kind": ["hall"], "region": "zuerich"}');

        $page = $this->query->bySlug('bern/hochzeitssaal');

        self::assertInstanceOf(LandingPageView::class, $page);
        self::assertSame(['kind' => ['hall'], 'region' => 'bern'], self::sorted($page->selection()));
    }

    public function test_the_regions_are_the_hubs_and_the_areas_with_a_published_venue_by_name(): void
    {
        $this->inRegion('fricktal', $this->inCanton(Canton::AG, 1, VenueStatus::Unpublished)[0]);
        $this->inRegion('rheintal', $this->inCanton(Canton::SG, 1)[0]);
        $statements = $this->statements();

        $regions = $this->query->regions();

        self::assertCount(1, $statements->getData()['default'] ?? []);
        // Rheintal stands between Ostschweiz and Tessin; Fricktal's only venue is not published.
        self::assertSame([...\array_slice(self::HUBS, 0, 6), 'rheintal', ...\array_slice(self::HUBS, 6)], self::slugs($regions));
        foreach ($regions as $region) {
            self::assertSame(LandingPageType::Region, $region->type);
            self::assertSame($region->slug, $region->regionSlug);
        }

        $footer = self::getContainer()->get(LandingFooter::class);
        self::assertInstanceOf(LandingFooter::class, $footer);
        self::assertSame(self::HUBS, array_column($footer->hubs(), 'slug'), 'The footer keeps the hubs alone.');
    }

    public function test_only_a_regions_own_page_has_an_illustration(): void
    {
        self::assertSame('luzern', $this->page('luzern')->illustration());
        self::assertSame('vierwaldstaettersee', $this->page('zentralschweiz')->illustration());
        self::assertNull($this->page('schloss')->illustration());
        self::assertNull($this->page('zuerich/hochzeitssaal')->illustration());
    }

    public function test_all_pages_come_by_slug(): void
    {
        $statements = $this->statements();

        $pages = $this->query->all();

        self::assertCount(1, $statements->getData()['default'] ?? []);
        self::assertCount(53, $pages);
        self::assertSame($this->connection->fetchFirstColumn('SELECT slug FROM landing_pages ORDER BY slug'), self::slugs($pages));
        $combo = array_values(array_filter($pages, static fn (LandingPageView $page): bool => 'zuerich/hochzeitssaal' === $page->slug));
        self::assertEquals([$this->query->bySlug('zuerich/hochzeitssaal')], $combo, 'The same view as bySlug() gives.');
    }

    public function test_a_hub_page_lists_its_areas_and_the_kind_pages(): void
    {
        $page = $this->page('vierwaldstaettersee');
        $statements = $this->statements();

        $related = $this->query->related($page);

        self::assertCount(1, $statements->getData()['default'] ?? []);
        self::assertSame(['luzern', 'schwyz', 'sempachersee', 'zug'], self::slugs($related['children']));
        self::assertNull($related['parent']);
        self::assertSame([], $related['breadcrumb']);
        self::assertSame(['zentralschweiz'], self::slugs($related['siblings']));
        self::assertSame(self::KINDS, self::slugs($related['kinds']));
        self::assertEquals($this->query->bySlug('luzern'), $related['children'][0]);
    }

    public function test_hub_pages_that_share_a_canton_are_siblings(): void
    {
        $page = $this->page('zentralschweiz');
        $statements = $this->statements();

        $related = $this->query->related($page);

        self::assertCount(1, $statements->getData()['default'] ?? []);
        self::assertSame(['vierwaldstaettersee'], self::slugs($related['siblings']));
        self::assertNull($related['parent']);
        self::assertSame([], $related['breadcrumb']);
        self::assertSame([], $related['children']);
        self::assertSame(self::KINDS, self::slugs($related['kinds']));

        self::assertSame([], $this->query->related($this->page('zuerich'))['siblings'], 'No other hub holds canton Zürich.');
    }

    public function test_an_area_page_lists_its_parent_its_siblings_and_the_kind_pages(): void
    {
        $page = $this->page('luzern');
        $statements = $this->statements();

        $related = $this->query->related($page);

        self::assertCount(1, $statements->getData()['default'] ?? []);
        self::assertSame('vierwaldstaettersee', $related['parent']?->slug);
        self::assertSame(['vierwaldstaettersee'], self::slugs($related['breadcrumb']));
        self::assertSame(['schwyz', 'sempachersee', 'zug'], self::slugs($related['siblings']));
        self::assertSame([], $related['children']);
        self::assertSame(self::KINDS, self::slugs($related['kinds']));
    }

    public function test_a_kind_and_a_modifier_page_list_the_hubs(): void
    {
        foreach (['schloss', 'kleine-hochzeit'] as $slug) {
            $page = $this->page($slug);
            $statements = $this->statements();

            $related = $this->query->related($page);

            self::assertCount(1, $statements->getData()['default'] ?? [], $slug);
            self::assertSame(self::HUBS, self::slugs($related['kinds']), $slug);
            self::assertNull($related['parent'], $slug);
            self::assertSame([], $related['breadcrumb'], $slug);
            self::assertSame([], $related['children'], $slug);
            self::assertSame([], $related['siblings'], $slug);
        }
    }

    public function test_the_combination_lists_its_region_the_areas_beside_it_and_the_kind_pages(): void
    {
        $related = $this->query->related($this->page('zuerich/hochzeitssaal'));

        self::assertSame('zuerich', $related['parent']?->slug);
        self::assertSame(['zuerich'], self::slugs($related['breadcrumb']));
        self::assertSame(['winterthur', 'zuercher-oberland', 'zuerichsee'], self::slugs($related['siblings']));
        self::assertSame([], $related['children']);
        self::assertSame(self::KINDS, self::slugs($related['kinds']));

        self::assertSame(
            ['zuerich/hochzeitssaal', 'winterthur', 'zuercher-oberland', 'zuerichsee'],
            self::slugs($this->query->related($this->page('zuerich'))['children']),
            'The combination is a page below its region.',
        );
    }

    public function test_a_combination_also_lists_the_page_its_second_segment_names(): void
    {
        $this->addCombo('bern/kleine-hochzeit', 'bern', '{"guests": "50"}');

        $related = $this->query->related($this->page('bern/kleine-hochzeit'));

        $kinds = self::slugs($related['kinds']);
        self::assertContains('kleine-hochzeit', $kinds, 'A modifier page, so not among the kind pages by its type.');
        self::assertCount(12, $kinds);
        self::assertSame([], array_diff(self::KINDS, $kinds));
    }

    public function test_the_breadcrumb_holds_two_parents_at_most_from_the_top_down(): void
    {
        $this->addCombo('luzern/hochzeitssaal', 'luzern', '{"kind": ["hall"]}');
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO landing_pages (id, slug, name, type, criteria, parent_id)
            SELECT uuidv7(), 'ganz-unten', 'Ganz unten', 'modifier', '{"guests": "50"}', id FROM landing_pages WHERE slug = 'luzern/hochzeitssaal'
            SQL);

        $second = $this->query->related($this->page('luzern/hochzeitssaal'));
        self::assertSame(['vierwaldstaettersee', 'luzern'], self::slugs($second['breadcrumb']));
        self::assertSame('luzern', $second['parent']?->slug);
        self::assertSame(['ganz-unten'], self::slugs($second['children']));

        $third = $this->query->related($this->page('ganz-unten'));
        self::assertSame(['luzern', 'luzern/hochzeitssaal'], self::slugs($third['breadcrumb']));
        self::assertSame('luzern/hochzeitssaal', $third['parent']?->slug);
    }

    /**
     * No CHECK guards the items' shape (SaveLandingPageHandler does), so a row written past
     * the handler must not break a page.
     */
    public function test_texts_are_read_and_a_malformed_item_is_left_out(): void
    {
        $this->connection->executeStatement(<<<'SQL'
            UPDATE landing_pages SET
                indexable = FALSE, title = 'Heiraten im Schloss', meta_description = 'Schlösser für eure Hochzeit.', h1 = 'Schlösser', intro = 'Feiert im **Schloss**.',
                criteria = '{"kind": ["castle"], "capacity_min": 80, "style": ["rustic", 3], "q": "see"}',
                sections = '[{"heading": "Feiern", "body": "Im **Saal**."}, {"heading": "Ohne Text"}, "nur Text"]',
                faq = '[{"question": "Was kostet es?", "answer": "Viel.", "extra": 1}, {"question": 7, "answer": "Nein."}]'
            WHERE slug = 'schloss'
            SQL);

        $page = $this->page('schloss');

        self::assertFalse($page->indexable);
        self::assertSame('Heiraten im Schloss', $page->title);
        self::assertSame('Schlösser für eure Hochzeit.', $page->metaDescription);
        self::assertSame('Schlösser', $page->h1);
        self::assertSame('Feiert im **Schloss**.', $page->intro);
        self::assertSame(['kind' => ['castle'], 'q' => 'see'], self::sorted($page->criteria));
        self::assertSame([['heading' => 'Feiern', 'body' => 'Im **Saal**.']], $page->sections);
        self::assertSame([['question' => 'Was kostet es?', 'answer' => 'Viel.']], $page->faq);
    }

    public function test_indexable_keeps_the_pages_with_enough_venues_and_their_newest_change(): void
    {
        $castles = $this->withKind($this->inCanton(Canton::BE, 3), VenueKind::Castle);
        $this->withKind($this->inCanton(Canton::BE, 2), VenueKind::Winery);
        $this->backdate();
        $this->connection->executeStatement(
            'UPDATE venue_translations SET updated_at = :at WHERE venue_id = :id',
            ['at' => '2026-03-01 10:00:00+00', 'id' => $castles[1]->id()],
        );

        $indexable = $this->indexable(3);

        self::assertArrayHasKey('schloss', $indexable);
        self::assertSame(3, $indexable['schloss']['count']);
        self::assertSame('2026-03-01T10:00:00+00:00', $indexable['schloss']['lastmod']->format('c'));
        self::assertArrayNotHasKey('weingut', $indexable, 'Two venues are under the threshold.');
        self::assertArrayHasKey('weingut', $this->indexable(2));
    }

    public function test_indexable_leaves_out_a_page_marked_not_indexable(): void
    {
        $this->withKind($this->inCanton(Canton::BE, 3), VenueKind::Castle);
        $this->connection->executeStatement("UPDATE landing_pages SET indexable = FALSE WHERE slug = 'schloss'");

        self::assertArrayNotHasKey('schloss', $this->indexable(3));
    }

    public function test_indexable_takes_the_pages_own_date_when_it_is_newer(): void
    {
        $this->withKind($this->inCanton(Canton::BE, 3), VenueKind::Castle);
        $this->backdate();
        $this->connection->executeStatement("UPDATE landing_pages SET updated_at = '2026-05-01 10:00:00+00' WHERE slug = 'schloss'");

        self::assertSame('2026-05-01T10:00:00+00:00', $this->indexable(3)['schloss']['lastmod']->format('c'));
    }

    /**
     * @return array<string, array{page: LandingPageView, count: int, lastmod: \DateTimeImmutable}>
     */
    private function indexable(int $minVenues): array
    {
        $bySlug = [];
        foreach ($this->query->indexable($minVenues) as $entry) {
            $bySlug[$entry['page']->slug] = $entry;
        }

        return $bySlug;
    }

    /** Every page, venue and translation to old dates, so one edit decides. */
    private function backdate(): void
    {
        $this->connection->executeStatement("UPDATE landing_pages SET updated_at = '2025-06-01 10:00:00+00'");
        foreach (['venues', 'venue_translations', 'venue_photos'] as $table) {
            $this->connection->executeStatement(\sprintf('UPDATE %s SET updated_at = :at', $table), ['at' => '2026-01-01 10:00:00+00']);
        }
    }

    private function addCombo(string $slug, string $regionSlug, string $criteria): void
    {
        $this->connection->executeStatement(<<<'SQL'
            INSERT INTO landing_pages (id, slug, name, type, region_id, criteria, parent_id)
            SELECT uuidv7(), :slug, 'Testseite', 'combo', r.id, CAST(:criteria AS jsonb), p.id
            FROM regions r JOIN landing_pages p ON p.slug = r.slug
            WHERE r.slug = :region
            SQL, ['slug' => $slug, 'criteria' => $criteria, 'region' => $regionSlug]);
    }

    private function inRegion(string $slug, Venue $venue): void
    {
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source) SELECT :venue, id, 'rule' FROM regions WHERE slug = :slug",
            ['venue' => $venue->id(), 'slug' => $slug],
        );
    }

    private function page(string $slug): LandingPageView
    {
        $page = $this->query->bySlug($slug);
        self::assertInstanceOf(LandingPageView::class, $page);

        return $page;
    }

    /**
     * @param list<LandingPageView> $pages
     *
     * @return list<string>
     */
    private static function slugs(array $pages): array
    {
        return array_map(static fn (LandingPageView $page): string => $page->slug, $pages);
    }

    /**
     * JSONB keeps its own key order, so a stored query is compared with sorted keys.
     *
     * @param array<string, string|list<string>> $query
     *
     * @return array<string, string|list<string>>
     */
    private static function sorted(array $query): array
    {
        ksort($query);

        return $query;
    }

    private function statements(): BacktraceDebugDataHolder
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);
        $holder->reset();

        return $holder;
    }
}
