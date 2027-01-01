<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Canton as CantonRow;
use App\Geo\ValueObject\Canton;
use App\Shared\ReadModel\ContentBlocks;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Cms\ResetsContentBlocks;
use App\Tests\Support\Search\LandingFixtures;
use App\Venues\Command\AssignVenueRegions;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueKind;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * The landing pages of `landing_pages` (#66, S21): `/{slug}` and `/{region}/hochzeitssaal`, the last public routes.
 * Region membership comes from AssignVenueRegions, as the write side sets it. The client shares the test's
 * connection (no reboot), so the venues and page texts written here are visible to the request and rolled back.
 */
final class LandingPageTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use LandingFixtures;
    use ResetsContentBlocks;

    private KernelBrowser $client;
    private Connection $connection;
    /** @var array{mixed, mixed}|null */
    private ?array $savedKey = null;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->resetContentBlocks();
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        $this->resetContentBlocks();
        parent::tearDown();
        if (null !== $this->savedKey) {
            [$_SERVER['GOOGLE_MAPS_JS_KEY'], $_ENV['GOOGLE_MAPS_JS_KEY']] = $this->savedKey;
        }
    }

    public function test_a_region_page_renders_its_parts_in_r17_order(): void
    {
        $zurich = $this->names($this->inRegions($this->inCanton(Canton::ZH, 3)));
        $this->inRegions($this->inCanton(Canton::BE, 2));
        $this->write('zuerich', [
            'intro' => 'Alle Locations stehen in [der Übersicht](/locations).',
            'sections' => [['heading' => 'Heiraten in Zürich', 'body' => 'Ein **Abschnitt**.']],
            'faq' => [['question' => 'Wie viele Gäste?', 'answer' => 'Bis *500*.']],
        ]);

        $crawler = $this->get('/zuerich');

        self::assertSame($zurich, $this->cardNames($crawler));
        $html = (string) $this->client->getResponse()->getContent();
        $positions = array_map(static function (string $marker) use ($html): int {
            $position = strpos($html, $marker);
            self::assertNotFalse($position, $marker);

            return $position;
        }, ['<nav class="breadcrumb"', '<h1', 'class="listing-hero__intro"', 'class="listing-hero__count"', 'class="landing-hero__adjust"', 'class="listing__results"', 'class="landing__sections"', 'class="landing__faq"', 'class="landing__related"']);
        $sorted = $positions;
        sort($sorted);
        self::assertSame($sorted, $positions, 'Breadcrumb, h1, intro, count, link, cards, sections, FAQ, related.');

        self::assertCount(1, $crawler->filter('h1'));
        self::assertSelectorTextSame('h1', 'Hochzeitslocations Zürich');
        self::assertSame('/locations', $crawler->filter('.listing-hero__intro a')->attr('href'));
        self::assertSelectorTextSame('.listing-hero__count', '3 Locations');
        self::assertSame('/locations?region=zuerich#filter-more', $crawler->filter('.landing-hero__adjust a')->attr('href'));
        self::assertSelectorTextSame('.landing__section h2', 'Heiraten in Zürich');
        self::assertSame('Abschnitt', $crawler->filter('.landing__section strong')->text());
        self::assertSelectorTextSame('.landing__faq details summary', 'Wie viele Gäste?');
        self::assertSame('500', $crawler->filter('.landing__faq details em')->text());
        self::assertCount(0, $crawler->filter('.filter-bar, main [popover], .listing-hero [popover], .pagination'), 'No filter bar, no overlay, no pagination.');
        self::assertSame('landing', $crawler->filter('script[data-stats-page]')->attr('data-stats-page'));

        $faq = $this->jsonLd($crawler, 'FAQPage');
        self::assertSame('Wie viele Gäste?', $faq['mainEntity'][0]['name']);
        self::assertSame('<p>Bis <em>500</em>.</p>', $faq['mainEntity'][0]['acceptedAnswer']['text']);
        $this->assertPublicAndCookieFree();
    }

    public function test_a_region_page_shows_its_illustration_and_no_chips_in_the_head(): void
    {
        $this->inRegions($this->inCanton(Canton::ZH, 3));

        $crawler = $this->get('/zuerich');

        // The region's own picture beside the head: decoration, two sizes, not lazy (it is in the first screen).
        $picture = $crawler->filter('.landing-hero__split > img.landing-hero__picture');
        self::assertCount(1, $picture);
        self::assertSame('', $picture->attr('alt'));
        self::assertMatchesRegularExpression('#/images/regions/zuerich-[^/ ]*\.webp$#', (string) $picture->attr('src'));
        self::assertMatchesRegularExpression('#/images/regions/zuerich-400-[^/ ]*\.webp 400w, \S+ 800w$#', (string) $picture->attr('srcset'));
        self::assertSame('(min-width: 768px) min(34vw, 21rem), 5rem', $picture->attr('sizes'));
        self::assertNull($picture->attr('loading'));
        // "Filter anpassen" is a button beside the count. The head has no chips: the areas stand in "Verwandte Seiten".
        self::assertCount(1, $crawler->filter('.landing-hero__meta > .listing-hero__count + .landing-hero__adjust > a.btn'));
        self::assertCount(0, $crawler->filter('.landing-hero .quick-filter'));
        self::assertCount(1, $crawler->filter('.landing__related a[href="/zuerichsee"]'));

        // The combination is a child of /zuerich and a sibling of /winterthur: "Verwandte Seiten" links it.
        foreach (['/zuerich', '/winterthur'] as $path) {
            self::assertCount(1, $this->get($path)->filter('.landing__related a[href="/zuerich/hochzeitssaal"]'), $path);
        }

        // Zentralschweiz has no picture of its own yet and borrows the lake's.
        $borrowed = $this->get('/zentralschweiz')->filter('img.landing-hero__picture');
        self::assertCount(1, $borrowed);
        self::assertStringContainsString('/images/regions/vierwaldstaettersee-', (string) $borrowed->attr('src'));

        // A kind's page and a region's combination with a kind have neither.
        foreach (['/schloss', '/zuerich/hochzeitssaal'] as $path) {
            $other = $this->get($path);
            self::assertCount(0, $other->filter('.landing-hero__picture'), $path);
            self::assertCount(1, $other->filter('.landing-hero__adjust > a.btn'), $path);
        }
    }

    public function test_a_region_page_with_a_key_has_a_map_beside_the_list(): void
    {
        $this->setMapsKey();
        $this->inRegions($this->inCanton(Canton::ZH, 3));

        $crawler = $this->get('/zuerich');

        $map = $crawler->filter('.region-map > .region-map__panel > [data-near-me-map][role="region"]');
        self::assertCount(1, $map);
        self::assertSame('/_search/pins?region=zuerich', $map->attr('data-near-me-src'));
        self::assertNull($map->attr('data-near-me-pins'));
        self::assertSame('test-key', $map->attr('data-maps-key'));
        self::assertStringStartsWith('Karte der Locations: ', (string) $map->attr('aria-label'));
        self::assertCount(3, $crawler->filter('.region-map > ol[data-near-me-list] > .listing__item'));
        // Hidden until region-map.js runs: without JS there is no map to open.
        self::assertSame('', $crawler->filter('.region-map > button[data-region-map-toggle]')->attr('hidden'));
        self::assertCount(1, $crawler->filter('script[src*="/js/near-me-"]'));
        self::assertCount(1, $crawler->filter('script[src*="/js/region-map-"]'));
        self::assertStringNotContainsString('googleapis', (string) $this->client->getResponse()->getContent());
    }

    public function test_other_pages_and_an_empty_region_have_no_map(): void
    {
        $this->setMapsKey();
        $this->venue(Canton::ZH, VenueKind::Castle, 200);

        // A kind, a combination, and a region without a venue.
        foreach (['/schloss', '/zuerich/hochzeitssaal', '/tessin'] as $path) {
            $this->assertNoMap($this->get($path), $path);
        }
    }

    public function test_without_a_key_a_region_page_has_no_map(): void
    {
        $this->inRegions($this->inCanton(Canton::ZH, 3));

        $crawler = $this->get('/zuerich');

        $this->assertNoMap($crawler, '/zuerich');
        self::assertCount(1, $crawler->filter('.landing > ol.listing__results'));
    }

    public function test_a_region_page_with_several_kinds_has_no_kind_chips(): void
    {
        $this->venue(Canton::ZH, VenueKind::Restaurant, 100);
        $this->venue(Canton::ZH, VenueKind::Castle, 100);
        $this->venue(Canton::ZH, VenueKind::Hall, 100);

        // The kinds are a filter: "Filter anpassen" opens the dialog that holds them.
        self::assertCount(0, $this->get('/zuerich')->filter('.landing-hero .quick-filter'));
    }

    public function test_the_phones_search_button_opens_the_filter_dialog_with_the_pages_selection(): void
    {
        $this->inRegions($this->inCanton(Canton::ZH, 1));

        self::assertSame('/locations?region=zuerich#filter-more', $this->get('/zuerich')->filter('.site-header a.site-search__open')->attr('href'));
    }

    public function test_the_lean_card_has_one_photo_no_summary_and_the_merken_button(): void
    {
        $venue = $this->inRegions($this->inCanton(Canton::ZH, 1))[0];

        $crawler = $this->get('/zuerich');

        $card = $crawler->filter('.listing__results > .listing__item > article.card');
        self::assertCount(1, $card);
        self::assertSame((string) $venue->number(), $card->attr('data-stats-venue'));
        self::assertCount(0, $card->filter('.carousel, .card__summary'));
        self::assertCount(1, $card->filter('.card__media > a.card__photo-link[aria-hidden="true"][tabindex="-1"]'));
        self::assertSame($venue->name(), $card->filter('h2.card__title .card__link')->text());
        self::assertCount(1, $card->filter('form.merken'));
    }

    public function test_premium_is_the_lean_cards_only_badge(): void
    {
        $zurich = repository(CantonRow::class)->find(Canton::ZH->value);
        \assert($zurich instanceof CantonRow);
        $premium = VenueFactory::new()->withoutLocation($zurich)->package(Package::Premium)->award(Award::Empfehlung)->create(['name' => 'Premium mit Auszeichnung']);
        $free = VenueFactory::new()->withoutLocation($zurich)->create(['name' => 'Gratis ohne Auszeichnung']);
        VenueTranslationFactory::createOne(['venue' => $premium]);
        VenueTranslationFactory::createOne(['venue' => $free]);
        $this->inRegions([$free, $premium]);

        $cards = $this->get('/zuerich')->filter('.listing__results > .listing__item > article.card');

        self::assertCount(2, $cards);
        self::assertSame('Premium mit Auszeichnung', $cards->eq(0)->filter('h2.card__title .card__link')->text());
        self::assertCount(1, $cards->eq(0)->filter('h2.card__title .badge--premium'));
        self::assertCount(1, $cards->eq(0)->filter('.badge'), 'An award shows on the detail page only.');
        self::assertCount(0, $cards->eq(1)->filter('.badge'));
    }

    public function test_an_empty_faq_prints_no_faq_block_and_no_faq_page(): void
    {
        $this->inRegions($this->inCanton(Canton::ZH, 3));

        $crawler = $this->get('/zuerich');

        self::assertCount(0, $crawler->filter('.landing__faq, main details'));
        self::assertStringNotContainsString('FAQPage', (string) $this->client->getResponse()->getContent());
    }

    public function test_the_breadcrumb_runs_home_parent_page_with_its_json_ld(): void
    {
        $crawler = $this->get('/luzern');

        $items = $crawler->filter('nav.breadcrumb li.breadcrumb__item');
        self::assertSame(['Startseite', 'Vierwaldstättersee', 'Luzern'], $items->each(static fn (Crawler $item): string => $item->text()));
        self::assertSame('http://localhost/', $items->eq(0)->filter('a')->attr('href'));
        self::assertSame('http://localhost/vierwaldstaettersee', $items->eq(1)->filter('a')->attr('href'));
        self::assertCount(0, $items->eq(2)->filter('a'));
        self::assertSame([
            ['@type' => 'ListItem', 'position' => 1, 'name' => 'Startseite', 'item' => 'http://localhost/'],
            ['@type' => 'ListItem', 'position' => 2, 'name' => 'Vierwaldstättersee', 'item' => 'http://localhost/vierwaldstaettersee'],
            ['@type' => 'ListItem', 'position' => 3, 'name' => 'Luzern'],
        ], $this->jsonLd($crawler, 'BreadcrumbList')['itemListElement']);
    }

    public function test_a_kriens_venue_is_on_the_lake_page_and_on_luzern(): void
    {
        $kriens = $this->inRegions($this->inTown('Kriens', 1));
        $this->inRegions($this->inCanton(Canton::ZH, 1));

        self::assertSame($this->names($kriens), $this->cardNames($this->get('/vierwaldstaettersee')));
        self::assertSame($this->names($kriens), $this->cardNames($this->get('/luzern')));
        self::assertSame([], $this->cardNames($this->get('/bern')));
    }

    public function test_zentralschweiz_lists_luzern_and_zug_and_links_with_the_lake_page(): void
    {
        $inside = $this->names($this->inRegions([...$this->inTown('Kriens', 1), ...$this->inCanton(Canton::ZG, 1)]));
        $this->inRegions($this->inCanton(Canton::ZH, 1));

        $crawler = $this->get('/zentralschweiz');

        self::assertEqualsCanonicalizing($inside, $this->cardNames($crawler));
        self::assertContains('/vierwaldstaettersee', $this->relatedPaths($crawler));
        self::assertContains('/zentralschweiz', $this->relatedPaths($this->get('/vierwaldstaettersee')));
    }

    public function test_the_hall_page_lists_halls_from_eighty_guests_only(): void
    {
        $hall80 = $this->venue(Canton::BE, VenueKind::Hall, 80);
        $this->venue(Canton::BE, VenueKind::Hall, 79);
        $this->venue(Canton::BE, VenueKind::Castle, 200);

        self::assertSame([$hall80->name()], $this->cardNames($this->get('/hochzeitssaal')));
        self::assertSame([$hall80->name()], $this->cardNames($this->get('/hochzeitssaal?kind[]=castle&capacity_min=1')), 'The query string never changes the list.');
    }

    public function test_the_combination_needs_the_region_the_kind_and_eighty_guests(): void
    {
        $match = $this->venue(Canton::ZH, VenueKind::Hall, 120);
        $this->venue(Canton::BE, VenueKind::Hall, 120);
        $this->venue(Canton::ZH, VenueKind::Hall, 79);
        $this->venue(Canton::ZH, VenueKind::Castle, 200);

        $crawler = $this->get('/zuerich/hochzeitssaal');

        self::assertSame([$match->name()], $this->cardNames($crawler));
        self::assertSame('http://localhost/zuerich/hochzeitssaal', $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame(['Startseite', 'Zürich', 'Hochzeitssaal Zürich'], $crawler->filter('nav.breadcrumb li')->each(static fn (Crawler $item): string => $item->text()));
    }

    public function test_a_page_without_venues_still_renders_heading_placeholder_and_related_links(): void
    {
        $crawler = $this->get('/zuerich/hochzeitssaal');

        self::assertSelectorTextSame('h1', 'Hochzeitssaal Zürich: Hochzeitslocations');
        self::assertSelectorTextContains('.listing-hero__intro', 'Hochzeitssaal Zürich: Hier ist noch keine Hochzeitslocation eingetragen.');
        self::assertSame('/locations', $crawler->filter('.listing-hero__intro a')->attr('href'));
        self::assertCount(0, $crawler->filter('.listing__results'));
        $related = $this->relatedPaths($crawler);
        self::assertContains('/zuerich', $related);
        self::assertContains('/hochzeitssaal', $related);
    }

    public function test_unknown_paths_are_404_without_a_shared_cache(): void
    {
        foreach (['/gibt-es-nicht', '/gibt-es-nicht/hochzeitssaal'] as $uri) {
            $this->client->request('GET', $uri);
            self::assertResponseStatusCodeSame(404, $uri);
            self::assertSame('no-cache, private', $this->client->getResponse()->headers->get('Cache-Control'), $uri);
        }
    }

    public function test_other_root_paths_reach_their_own_controllers(): void
    {
        foreach (['/merkliste' => 'merkliste', '/impressum' => 'impressum', '/health' => 'health', '/in-meiner-naehe' => 'nearby', '/location/x' => 'venue_show'] as $uri => $route) {
            $this->client->request('GET', $uri);
            self::assertSame($route, $this->client->getRequest()->attributes->get('_route'), $uri);
        }
    }

    public function test_the_two_landing_routes_are_the_last_routes(): void
    {
        $router = self::getContainer()->get('router');
        self::assertInstanceOf(RouterInterface::class, $router);
        $names = array_keys($router->getRouteCollection()->all());

        self::assertSame(['listing_landing.de', 'listing_landing_combo.de'], \array_slice($names, -2));
    }

    public function test_the_page_runs_at_most_five_queries(): void
    {
        $this->inRegions($this->inCanton(Canton::ZH, 3));
        $this->get('/zuerich');
        $blocks = self::getContainer()->get(ContentBlocks::class);
        self::assertInstanceOf(ContentBlocks::class, $blocks);
        $blocks->refresh();
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        $holder->reset();
        $this->get('/zuerich');

        // Lookup, known terms, cards, photos, related.
        $queries = \count($holder->getData()['default'] ?? []);
        if ('1' === getenv('SEARCH_PERF_REPORT')) {
            fwrite(\STDERR, \sprintf("[queries] landing page %d\n", $queries));
        }
        self::assertLessThanOrEqual(5, $queries);
    }

    #[DataProvider('seededSlugs')]
    public function test_every_seeded_page_answers_with_a_title_and_one_h1(string $slug): void
    {
        $crawler = $this->get('/'.$slug);

        self::assertNotSame('', trim($crawler->filter('title')->text()));
        self::assertCount(1, $crawler->filter('h1'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function seededSlugs(): iterable
    {
        $seed = json_decode((string) file_get_contents(\dirname(__DIR__, 3).'/data/landing/seed.json'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($seed);
        self::assertIsArray($seed['pages']);
        foreach ($seed['pages'] as $page) {
            self::assertIsArray($page);
            self::assertIsString($page['slug']);
            yield $page['slug'] => [$page['slug']];
        }
    }

    /**
     * @param array{intro?: string, sections?: list<array{heading: string, body: string}>, faq?: list<array{question: string, answer: string}>} $texts
     */
    private function write(string $slug, array $texts): void
    {
        $this->connection->executeStatement(
            'UPDATE landing_pages SET intro = COALESCE(:intro, intro), sections = COALESCE(CAST(:sections AS jsonb), sections), faq = COALESCE(CAST(:faq AS jsonb), faq) WHERE slug = :slug',
            [
                'slug' => $slug,
                'intro' => $texts['intro'] ?? null,
                'sections' => isset($texts['sections']) ? json_encode($texts['sections'], \JSON_THROW_ON_ERROR) : null,
                'faq' => isset($texts['faq']) ? json_encode($texts['faq'], \JSON_THROW_ON_ERROR) : null,
            ],
        );
    }

    /**
     * @param list<Venue> $venues
     *
     * @return list<Venue>
     */
    private function inRegions(array $venues): array
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        foreach ($venues as $venue) {
            $bus->dispatch(new AssignVenueRegions($venue->number()));
        }

        return $venues;
    }

    /**
     * @return list<string>
     */
    private function relatedPaths(Crawler $crawler): array
    {
        return $crawler->filter('.landing__related a')->each(static fn (Crawler $link): string => (string) $link->attr('href'));
    }

    private function venue(Canton $canton, VenueKind $kind, int $capacityMax): Venue
    {
        $venue = VenueFactory::new()->withoutLocation(repository(CantonRow::class)->find($canton->value))->mainKind($kind)->create(['capacityMax' => $capacityMax, 'capacityMin' => null]);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $this->inRegions([$venue])[0];
    }

    /** Before the first request: the controller reads the key when the container builds it. */
    private function setMapsKey(): void
    {
        $this->savedKey = [$_SERVER['GOOGLE_MAPS_JS_KEY'] ?? null, $_ENV['GOOGLE_MAPS_JS_KEY'] ?? null];
        $_SERVER['GOOGLE_MAPS_JS_KEY'] = $_ENV['GOOGLE_MAPS_JS_KEY'] = 'test-key';
    }

    private function assertNoMap(Crawler $crawler, string $path): void
    {
        self::assertCount(0, $crawler->filter('.region-map, [data-near-me-map], [data-region-map-toggle]'), $path);
        self::assertCount(0, $crawler->filter('script[src*="/js/near-me-"], script[src*="/js/region-map-"]'), $path);
    }

    private function get(string $uri): Crawler
    {
        $crawler = $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful($uri);

        return $crawler;
    }

    private function assertPublicAndCookieFree(): void
    {
        $response = $this->client->getResponse();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('public', $cacheControl);
        self::assertMatchesRegularExpression('/\bs-maxage=\d+\b/', $cacheControl);
        self::assertFalse($response->headers->has('Set-Cookie'));
        self::assertSame([], $this->client->getCookieJar()->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function jsonLd(Crawler $crawler, string $type): array
    {
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode((string) $script->textContent, true, flags: \JSON_THROW_ON_ERROR);
            if (\is_array($data) && $type === ($data['@type'] ?? null)) {
                return $data;
            }
        }
        self::fail('No '.$type.' JSON-LD.');
    }

    /**
     * @return list<string> sorted
     */
    private function cardNames(Crawler $crawler): array
    {
        $names = $crawler->filter('article.card .card__link')->each(static fn (Crawler $link): string => $link->text());
        sort($names);

        return $names;
    }

    /**
     * @param list<Venue> $venues
     *
     * @return list<string> sorted
     */
    private function names(array $venues): array
    {
        $names = array_map(static fn (Venue $venue): string => $venue->name(), $venues);
        sort($names);

        return $names;
    }
}
