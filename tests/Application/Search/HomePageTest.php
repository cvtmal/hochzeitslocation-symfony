<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenuePhotoTranslationFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\ValueObject\Canton;
use App\Search\ReadModel\HomeTilePhotosQuery;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\LandingPageView;
use App\Search\ReadModel\ListingCard;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\ReadModel\ContentBlocks;
use App\Shared\Translation\EnabledLocale;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Cms\ResetsContentBlocks;
use App\Tests\Support\Search\LandingFixtures;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The home page `/` (#36). Every test builds its own venues, and the client shares the test's
 * connection (no reboot), so they are visible and rolled back afterwards.
 */
final class HomePageTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;
    use ImportsTownDataset;
    use LandingFixtures;
    use ResetsContentBlocks;

    /** Two hours to the next Zurich midnight. */
    private const FROZEN_NOW = '2026-10-30 22:00:00 Europe/Zurich';
    private const CACHE_CONTROL = 'public, s-maxage=7200, stale-if-error=86400, stale-while-revalidate=86400';

    private const STAFF_TEXT = "**Ein Text** aus dem CMS.\n\n<script>alert(1)</script>";

    private KernelBrowser $client;
    private Connection $connection;

    protected function setUp(): void
    {
        self::mockTime(self::FROZEN_NOW);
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
    }

    public function test_the_page_has_its_sections_in_order_and_one_h1_inside_main(): void
    {
        $this->inCanton(Canton::ZH, 5);

        $crawler = $this->get('/');

        self::assertSame(
            [
                'Hochzeitslocations in der Schweiz',
                'Kategorien durchsuchen',
                'Hochzeitslocations nach Region',
                'In vier Schritten zur Traumlocation',
                'Locations im Spotlight',
                'Nach Lage suchen',
                'Plane deine Hochzeit',
                'Die passende Hochzeitslocation für deinen Tag',
            ],
            $crawler->filter('main section')->each(static fn (Crawler $section): string => $section->filter('h1, h2')->first()->text()),
        );
        self::assertCount(1, $crawler->filter('h1'));
        self::assertCount(1, $crawler->filter('main h1'));
    }

    public function test_the_hero_counts_published_venues_rounded_down_to_the_hundred(): void
    {
        $this->inCanton(Canton::ZH, 99);
        $this->inCanton(Canton::ZH, 3, VenueStatus::Unpublished);

        self::assertSame('Hochzeitslocations in der Schweiz', $this->get('/')->filter('h1')->text());

        $this->inCanton(Canton::ZH, 2);

        self::assertSame('Über 100 Hochzeitslocations in der Schweiz', $this->get('/')->filter('h1')->text());
    }

    public function test_a_landing_page_with_venues_gets_a_row_of_lean_cards_under_its_own_heading(): void
    {
        $this->withKind($this->inCanton(Canton::ZH, 5), VenueKind::Castle);

        $crawler = $this->get('/');

        // Only the castle page has venues here: one row, then the kinds (they follow the third row, or the last of
        // fewer), the teasers (the sixth) and the regions (the ninth). The settings are no block between the rows: they are the chips under the
        // head and, once, a row of tiles further down, after the guides.
        self::assertCount(1, $crawler->filter('main section.home-row'));
        self::assertSame('Kategorien durchsuchen', $crawler->filter('main section.home-row + section h2')->text());
        self::assertCount(1, $crawler->filter('main section.home-row + section + .home-teasers + #regionen'));
        self::assertCount(1, $crawler->filter('.home-settings'));
        self::assertCount(0, $crawler->filter('main section.home-row + .home-settings, main section.home-row + section + .home-settings'));
        self::assertSame('Schloss & Burg: Hochzeitslocations', $crawler->filter('.home-row h2')->text());
        self::assertSame('/schloss', $crawler->filter('.home-row .home-section__link')->attr('href'));
        self::assertStringContainsString('Alle anzeigen: ', $crawler->filter('.home-row .home-section__link')->text());

        // The cards stand under the row's h2, so their titles are h3; each is a real link to its venue.
        self::assertCount(5, $crawler->filter('.home-row__list > .home-row__card > article.card'));
        self::assertCount(5, $crawler->filter('.home-row h3.card__title > a.card__link[href^="/location/"]'));
        self::assertCount(0, $crawler->filter('.home-row h2.card__title'));
        self::assertCount(0, $crawler->filter('.home-row__list[aria-hidden]'));
        // The arrows page the list they name (js/home-rows.js); "back" leads nowhere at the start.
        self::assertSame('home-row-schloss', $crawler->filter('.home-row__list')->attr('id'));
        self::assertSame(
            [['Vorherige Locations: Schloss & Burg', 'home-row-schloss'], ['Weitere Locations: Schloss & Burg', 'home-row-schloss']],
            $crawler->filter('.home-row .home-section__head .home-row__nav > button[type="button"]')->extract(['aria-label', 'aria-controls']),
        );
        self::assertCount(1, $crawler->filter('.home-row .home-row__nav > button[data-row-prev][disabled]'));
        self::assertCount(1, $crawler->filter('.home-row .home-row__nav > button[data-row-next]:not([disabled])'));
        // The kinds are a row of their own with the same arrows.
        self::assertSame(
            [['Vorherige Kategorien', 'home-row-kinds'], ['Weitere Kategorien', 'home-row-kinds']],
            $crawler->filter('.home-tiles:not(.home-settings):not(.home-regions) .home-row__nav > button[type="button"]')->extract(['aria-label', 'aria-controls']),
        );

        // No published guide: the professionals' section is left out. The map is not part of the page.
        self::assertCount(0, $crawler->filter('.home-pros'));
        self::assertCount(0, $crawler->filter('.home-map'));
    }

    public function test_zuerich_and_vierwaldstaettersee_lead_the_rows_and_a_special_block_follows_every_third_row(): void
    {
        $venue = $this->withKind($this->inCanton(Canton::ZH, 1), VenueKind::Castle)[0];
        $inserted = $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source) SELECT :venue, id, 'rule' FROM regions WHERE slug IN ('bern', 'luzern', 'vierwaldstaettersee', 'zuerich')",
            ['venue' => $venue->id()],
        );
        self::assertSame(4, $inserted);

        $crawler = $this->get('/');

        self::assertSame(
            // Five rows here: the kinds after the third, the teasers and the regions after the last.
            ['/zuerich', '/vierwaldstaettersee', '/luzern', 'Kategorien durchsuchen', '/bern', '/schloss', 'teasers', 'Hochzeitslocations nach Region'],
            $crawler->filter('main .home-row, main .home-row + section:not(.home-row), main .home-teasers, main #regionen')->each(static fn (Crawler $block): string => match (true) {
                str_contains((string) $block->attr('class'), 'home-row') => (string) $block->filter('.home-section__link')->attr('href'),
                str_contains((string) $block->attr('class'), 'home-teasers') => 'teasers',
                default => $block->filter('h2')->text(),
            }),
        );
    }

    public function test_without_a_row_the_teasers_and_the_regions_still_show(): void
    {
        $crawler = $this->get('/');

        self::assertCount(0, $crawler->filter('.home-row'));
        self::assertCount(3, $crawler->filter('.home-teasers > .home-teaser'));
        self::assertCount(1, $crawler->filter('.home-teasers + #regionen'));
    }

    public function test_the_head_is_the_home_pages_own(): void
    {
        $crawler = $this->get('/');

        self::assertSame('http://localhost/', $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertSame('website', $crawler->filter('meta[property="og:type"]')->attr('content'));
        self::assertCount(0, $crawler->filter('meta[name="robots"]'));
        self::assertCount(1, $crawler->filter('link[rel="alternate"][hreflang="de-CH"]'));
        self::assertCount(1, $crawler->filter('link[rel="alternate"][hreflang="x-default"]'));
        self::assertStringContainsString('"WebSite"', $crawler->filter('script[type="application/ld+json"]')->text());
        self::assertSame('Hochzeitslocations in der Schweiz finden | Hochzeitslocation', $crawler->filter('title')->text());
        self::assertSame(
            'Finde die passende Hochzeitslocation in der Schweiz: nach Region, Location-Art und Gästezahl suchen und direkt bei der Location anfragen.',
            $crawler->filter('meta[name="description"]')->attr('content'),
        );
    }

    /** Demand 3: carousel.js stays off the page; #72 adds the search module, the redesign search-dock.js for the search that sticks under the hero and home-rows.js for the rows' arrows. */
    public function test_the_page_loads_the_layout_scripts_and_the_search_module(): void
    {
        $this->inCanton(Canton::ZH, 3);

        $crawler = $this->get('/');

        $scripts = $crawler->filter('script[src]')->each(static fn (Crawler $script): string => (string) $script->attr('src'));
        self::assertCount(7, $scripts);
        self::assertCount(1, array_filter($scripts, static fn (string $src): bool => str_contains($src, 'search-dock')));
        self::assertCount(1, array_filter($scripts, static fn (string $src): bool => str_contains($src, 'home-rows')));
        self::assertCount(1, array_filter($scripts, static fn (string $src): bool => str_contains($src, 'page-transition')));
        self::assertCount(1, array_filter($scripts, static fn (string $src): bool => str_contains($src, 'home-search')));
        self::assertCount(1, array_filter($scripts, static fn (string $src): bool => str_contains($src, 'overlay')));
        self::assertCount(1, array_filter($scripts, static fn (string $src): bool => str_contains($src, 'merkliste')));
        self::assertCount(1, array_filter($scripts, static fn (string $src): bool => str_contains($src, 'stats')));
        self::assertCount(0, array_filter($scripts, static fn (string $src): bool => str_contains($src, 'carousel')));
    }

    public function test_the_page_is_shared_cached_to_the_next_midnight_with_no_session_or_cookie(): void
    {
        $this->inCanton(Canton::ZH, 3);

        $this->get('/');

        $response = $this->client->getResponse();
        self::assertSame(self::CACHE_CONTROL, $response->headers->get('Cache-Control'));
        self::assertSame([], $response->headers->getCookies());
        self::assertNotContains('Cookie', $response->getVary());
    }

    public function test_the_form_submits_to_the_resolver_and_a_region_opens_its_landing_page(): void
    {
        $crawler = $this->get('/');
        $form = $crawler->filter('form.home-search');
        self::assertSame('/_search/suche', $form->attr('action'));
        self::assertSame('get', $form->attr('method'));

        $this->client->followRedirects();
        $this->client->submit($form->form(), ['wo' => 'Vierwald']);

        self::assertResponseIsSuccessful();
        self::assertSame('/vierwaldstaettersee', $this->client->getRequest()->getPathInfo());
    }

    public function test_a_kind_reaches_the_listing_criteria(): void
    {
        foreach ($this->inCanton(Canton::ZH, 5) as $venue) {
            VenueTermFactory::new()->term(TermGroup::Kind, 'castle')->create(['venue' => $venue]);
        }

        $this->client->followRedirects();
        $this->client->submit($this->get('/')->filter('form.home-search')->form(), ['wo' => '', 'kind' => 'castle']);

        self::assertResponseIsSuccessful();
        self::assertSame('/locations', $this->client->getRequest()->getPathInfo());
        $terms = self::getContainer()->get(KnownTermsQuery::class);
        self::assertInstanceOf(KnownTermsQuery::class, $terms);
        $criteria = SearchCriteria::fromQuery($this->client->getRequest()->query, $terms->all());
        self::assertNull($criteria->guests);
        self::assertSame(['kind' => ['castle']], $criteria->terms);
    }

    public function test_the_form_submitted_empty_is_the_unfiltered_listing(): void
    {
        $this->inCanton(Canton::ZH, 5);

        $form = $this->get('/')->filter('form.home-search')->form();
        $this->client->followRedirects();
        $crawler = $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSame('/locations', $this->client->getRequest()->getPathInfo());
        $terms = self::getContainer()->get(KnownTermsQuery::class);
        self::assertInstanceOf(KnownTermsQuery::class, $terms);
        self::assertEquals(SearchCriteria::none(), SearchCriteria::fromQuery($this->client->getRequest()->query, $terms->all()));
        self::assertCount(0, $crawler->filter('meta[name="robots"]'));
    }

    public function test_the_where_field_is_a_plain_text_input_and_the_kind_panel_holds_the_ten_kinds(): void
    {
        $crawler = $this->get('/');

        self::assertCount(0, $crawler->filter('#home-canton'));
        $where = $crawler->filter('input#home-where[name="wo"][type="text"]');
        self::assertCount(1, $where);
        self::assertSame('/_search/wo', $where->attr('data-suggest-url'));
        self::assertSame('Wo', $crawler->filter('label[for="home-where"]')->text());
        self::assertCount(1, $crawler->filter('input#home-where-value[type="hidden"][name="ort"]'));
        self::assertCount(1, $crawler->filter('ul#home-where-list[role="listbox"][hidden]'));
        // The rows of the empty field: "In der Nähe" as a link, then the most searched regions and lakes.
        self::assertSame(
            ['In der Nähe', 'Zürich', 'Luzern', 'Bern', 'Thurgau', 'Aargau', 'Basel', 'Bodensee', 'Vierwaldstättersee', 'Hallwilersee'],
            $crawler->filter('#home-where-list [role="option"] strong')->each(static fn (Crawler $name): string => $name->text()),
        );
        self::assertSame('/in-meiner-naehe', $crawler->filter('#home-where-list [role="option"]')->first()->attr('data-href'));
        self::assertSame('region:zuerich', $crawler->filter('#home-where-list [role="option"]')->eq(1)->attr('data-value'));

        // "Art": radios in a <details>, so the panel opens and submits without JS.
        $kinds = $crawler->filter('.home-search details input[type="radio"][name="kind"]');
        self::assertSame(
            // Most searched first (Ahrefs); Saal and Restaurant last, as parts of the search word.
            ['', 'castle', 'farm_barn', 'hotel', 'mountain_lodge', 'villa', 'winery', 'ship', 'garden_pavilion', 'hall', 'restaurant'],
            $kinds->each(static fn (Crawler $option): string => (string) $option->attr('value')),
        );
        self::assertSame(
            ['Alle Locations', 'Schloss & Burg', 'Bauernhof & Scheune', 'Hotel', 'Berghaus & Alp', 'Villa & Herrenhaus', 'Weingut', 'Schiff', 'Garten & Pavillon', 'Hochzeitssaal & Eventlokal', 'Restaurant & Gasthof'],
            $kinds->each(static fn (Crawler $option): string => $option->closest('label')?->text() ?? ''),
        );
        self::assertCount(1, $crawler->filter('.home-search input[name="kind"][value=""][checked]'));
    }

    public function test_the_search_has_no_guest_count(): void
    {
        $crawler = $this->get('/');

        self::assertCount(0, $crawler->filter('.home-search [name="guests"]'), 'The guest count stands in the filter dialog only.');
        self::assertSame(['Art'], $crawler->filter('.home-search details.home-search__pick > summary .home-search__label')->each(static fn (Crawler $label): string => $label->text()), 'The kind is the one panel beside "Wo".');
    }

    public function test_the_header_row_links_the_quick_filters_and_the_listings_dialog(): void
    {
        $crawler = $this->get('/');

        self::assertSame(
            // "In meiner Nähe" leads, then most searched first (Ahrefs); Saal and Restaurant last, as parts of the
            // search word. The four smaller settings stand here on the home page only: a phone has no other way to them.
            [['Alle', '/locations'], ['In meiner Nähe', '/in-meiner-naehe'], ['Am See', '/am-see'], ['Schloss', '/schloss'], ['Bauernhof', '/bauernhof-scheune'], ['In den Bergen', '/berge'], ['Freie Trauung', '/locations?ceremony[0]=free_ceremony'], ['Draussen', '/im-freien'], ['Mit Übernachtung', '/mit-uebernachtung'], ['Im Wald', '/locations?setting[0]=forest'], ['Weingut', '/weingut'], ['Am Fluss', '/locations?setting[0]=river'], ['In der Stadt', '/locations?setting[0]=city'], ['Auf dem Land', '/locations?setting[0]=countryside'], ['Saal', '/hochzeitssaal'], ['Restaurant', '/restaurant']],
            $crawler->filter('.site-header__quick a.quick-filter')->each(static fn (Crawler $link): array => [$link->text(), urldecode((string) $link->attr('href'))]),
        );
        // From md the row is hidden and the settings stand as chips under the head's line.
        self::assertSame(
            [['In meiner Nähe', '/in-meiner-naehe'], ['Am See', '/am-see'], ['In den Bergen', '/berge'], ['Im Wald', '/locations?setting[0]=forest'], ['Am Fluss', '/locations?setting[0]=river'], ['In der Stadt', '/locations?setting[0]=city'], ['Auf dem Land', '/locations?setting[0]=countryside']],
            $crawler->filter('.home-lage a.quick-filter')->each(static fn (Crawler $link): array => [$link->text(), urldecode((string) $link->attr('href'))]),
        );
        // The search's "Art" panel carries the topics as links, and the search the link to the dialog.
        self::assertSame(
            [['Freie Trauung', '/locations?ceremony[0]=free_ceremony'], ['Draussen', '/im-freien'], ['Mit Übernachtung', '/mit-uebernachtung'], ['Am See', '/am-see'], ['In den Bergen', '/berge'], ['Im Wald', '/locations?setting[0]=forest'], ['Am Fluss', '/locations?setting[0]=river'], ['In der Stadt', '/locations?setting[0]=city'], ['Auf dem Land', '/locations?setting[0]=countryside']],
            $crawler->filter('.home-dock .search-panel--tiles a.search-option')->each(static fn (Crawler $link): array => [$link->text(), urldecode((string) $link->attr('href'))]),
        );
        self::assertSame(['Themen', 'Lage', 'Gebäudeart'], $crawler->filter('.home-dock .search-panel--tiles .search-panel__title')->each(static fn (Crawler $title): string => $title->text()));
        $filter = $crawler->filter('.home-dock a.home-search__filter');
        self::assertSame('/locations#filter-more', $filter->attr('href'));
        self::assertSame('Filter', $filter->attr('aria-label'));
        // Only the home page's search has them: every other page's header keeps the kinds alone.
        $imprint = $this->get('/impressum');
        self::assertCount(0, $imprint->filter('.home-search a.search-option, .home-search__filter'));
        self::assertCount(11, $imprint->filter('.home-search input[name="kind"]'));
        self::assertCount(0, $this->get('/impressum')->filter('.site-header__quick'));
    }

    public function test_the_settings_stand_once_more_as_tiles_after_the_guides(): void
    {
        $crawler = $this->get('/');

        // Most searched first; See and Berge lead to their landing pages, the others filter the listing.
        self::assertSame(
            [['Am See', '/am-see'], ['In den Bergen', '/berge'], ['Im Wald', '/locations?setting[0]=forest'], ['Am Fluss', '/locations?setting[0]=river'], ['In der Stadt', '/locations?setting[0]=city'], ['Auf dem Land', '/locations?setting[0]=countryside']],
            $crawler->filter('.home-settings a.home-setting')->each(static fn (Crawler $link): array => [$link->text(), urldecode((string) $link->attr('href'))]),
        );
        self::assertCount(6, $crawler->filter('.home-settings .card--tile img[loading="lazy"][src*="/images/settings/"]'));
        // The kinds' look and arrows; the arrows page the list they name.
        self::assertCount(1, $crawler->filter('.home-settings.home-tiles .home-row__list--eight'));
        self::assertSame(
            [['Vorherige Lagen', 'home-row-settings'], ['Weitere Lagen', 'home-row-settings']],
            $crawler->filter('.home-settings .home-row__nav > button[type="button"]')->extract(['aria-label', 'aria-controls']),
        );
    }

    public function test_every_tile_links_to_its_landing_page(): void
    {
        $this->withKind($this->inCanton(Canton::ZH, 5), VenueKind::Castle);

        $links = $this->get('/')->filter('.home-category')->each(static fn (Crawler $tile): string => (string) $tile->attr('href'));

        // All thirteen kinds, most searched first: the five with a landing page of the controller, Bauernhof with its
        // own, the others as a filter of the listing.
        self::assertSame(
            ['/hochzeitssaal', '/restaurant', '/bauernhof-scheune', '/schloss', '/locations?kind[0]=ship', '/locations?kind[0]=industrial_loft', '/weingut', '/mit-uebernachtung', '/locations?kind[0]=villa', '/locations?kind[0]=garden_pavilion', '/locations?kind[0]=mountain_lodge', '/locations?kind[0]=monastery_chapel', '/locations?kind[0]=special'],
            array_map(urldecode(...), $links),
        );
    }

    public function test_a_configured_kind_tile_shows_its_photo_and_the_others_their_illustration(): void
    {
        [$venue] = $this->inCanton(Canton::ZH, 1);
        $photo = VenuePhotoFactory::createOne(['venue' => $venue, 'originalPath' => 'cms/7/tile-castle.jpg']);
        $this->flush();
        $this->configureTilePhotos(['castle' => 'tile-castle', 'ship' => 'gone']);

        $crawler = $this->get('/');

        $tiles = $crawler->filter('#home-row-kinds .card--tile');
        self::assertCount(13, $tiles);
        $castle = $tiles->eq(3);
        self::assertSame('Schloss', $castle->filter('.card__title')->text());
        self::assertSame(['image/avif', 'image/webp'], $castle->filter('source')->extract(['type']));
        self::assertSame([['/media/'.$venue->number().'/'.$photo->id().'-360.jpg', '', 'lazy']], $castle->filter('img')->extract(['src', 'alt', 'loading']));
        self::assertCount(12, $tiles->filter('img[src*="/images/kinds/"]'));
        self::assertCount(6, $crawler->filter('.home-settings .card--tile img[src*="/images/settings/"]'));
    }

    public function test_spotlight_shows_the_head_of_the_listing_with_one_photo_each(): void
    {
        $venues = $this->inCanton(Canton::ZH, 4);
        $premium = VenueFactory::new()->package(Package::Premium)->create(['name' => 'Schloss Bezahlt', 'town' => $this->town('Stäfa')]);
        VenueTranslationFactory::createOne(['venue' => $premium]);
        foreach ([...$venues, $premium] as $venue) {
            $this->photos($venue, 2);
        }
        $this->flush();

        $crawler = $this->get('/');

        $query = self::getContainer()->get(ListingQuery::class);
        self::assertInstanceOf(ListingQuery::class, $query);
        $expected = array_map(static fn (ListingCard $card): string => $card->name, $query->first(3, 1, 'de'));
        $cards = $crawler->filter('.home-spotlight .card');
        self::assertCount(3, $cards);
        self::assertSame($expected, $cards->each(static fn (Crawler $card): string => $card->filter('.card__link')->text()));
        self::assertSame('Schloss Bezahlt', $expected[0]);
        self::assertCount(3, $crawler->filter('.home-spotlight .card img'), 'One img per card: the carousel controls stay hidden.');
        self::assertCount(3, $crawler->filter('.home-spotlight h3.card__title'));
        self::assertCount(3, $crawler->filter('.home-spotlight [data-merken]'));
        self::assertCount(0, $crawler->filter('.home-spotlight img[loading="eager"]'));
    }

    public function test_spotlight_links_once_to_the_premium_view_of_the_map_and_the_page_loads_no_google_maps(): void
    {
        $this->inCanton(Canton::ZH, 1);
        $this->flush();

        $crawler = $this->get('/');
        $html = (string) $crawler->html();

        $links = $crawler->filter('main a[href="/in-meiner-naehe?package=premium"]');
        self::assertCount(1, $links);
        self::assertCount(1, $crawler->filter('.home-spotlight a[href="/in-meiner-naehe?package=premium"]'));
        self::assertSame('Premium-Locations auf der Karte', $links->text());
        self::assertStringNotContainsString('maps.googleapis.com', $html);
        self::assertStringNotContainsString('data-near-me-map', $html);
    }

    public function test_the_first_rows_first_photo_is_the_lcp_image_and_its_second_is_eager(): void
    {
        foreach ($this->withKind($this->inCanton(Canton::ZH, 3), VenueKind::Castle) as $venue) {
            $this->photos($venue, 1);
        }
        $this->flush();

        $crawler = $this->get('/');

        // Without a hero photo the first row carries the largest image: one high, one eager at low priority, the
        // rest lazy.
        $images = $crawler->filter('.home-row')->first()->filter('.home-row__card img');
        self::assertCount(3, $images);
        self::assertSame(['high', 'low', null], $images->each(static fn (Crawler $image): ?string => $image->attr('fetchpriority')));
        self::assertSame('lazy', $images->eq(2)->attr('loading'));
        self::assertCount(1, $crawler->filter('[fetchpriority="high"]'));
    }

    public function test_the_share_image_is_the_photo_at_the_configured_hash(): void
    {
        $hash = self::getContainer()->getParameter('home.hero_photo');
        self::assertIsString($hash);
        [$venue] = $this->inCanton(Canton::ZH, 1);
        $this->photos($venue, 1);
        $photo = VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 2, 'originalPath' => 'content/hero/'.$hash.'.jpg']);
        VenuePhotoTranslationFactory::createOne(['photo' => $photo, 'alt' => 'Der See im Abendlicht']);
        $this->flush();

        $crawler = $this->get('/');

        $this->assertShareImageWithoutHeroPhoto($crawler, $photo->id());
    }

    public function test_the_share_image_falls_back_on_the_first_card_with_a_photo(): void
    {
        [$first] = $this->inCanton(Canton::ZH, 1);
        $photo = VenuePhotoFactory::createOne(['venue' => $first, 'position' => 1]);
        VenuePhotoTranslationFactory::createOne(['photo' => $photo, 'alt' => 'Das Haus am Hang']);
        $this->flush();

        $crawler = $this->get('/');

        $this->assertShareImageWithoutHeroPhoto($crawler, $photo->id());
    }

    public function test_the_catalogue_text_stands_until_staff_store_one(): void
    {
        $crawler = $this->get('/');

        self::assertCount(2, $crawler->filter('.home-about__text p'));
        self::assertCount(7, $crawler->filter('.home-about__kinds dt'));
        self::assertCount(0, $crawler->filter('.home-about__staff'));

        $this->storeText();
        $crawler = $this->get('/');

        self::assertSame('Ein Text', $crawler->filter('.home-about__staff strong')->text());
        self::assertStringNotContainsString('Jede Hochzeit ist einzigartig', $crawler->filter('.home-about__text')->text());
        self::assertCount(7, $crawler->filter('.home-about__kinds dt'));
        self::assertCount(0, $crawler->filter('.home-about script'));
        self::assertStringNotContainsString('<script>alert', (string) $this->client->getResponse()->getContent());
    }

    public function test_every_region_with_a_venue_has_a_tile_with_the_picture_of_its_own_page(): void
    {
        $this->inEveryRegion($this->inCanton(Canton::ZH, 1)[0]);

        $crawler = $this->get('/');

        // By name, as the query orders them; every region's page is linked, so no link is lost.
        $tiles = $crawler->filter('#regionen .card--tile');
        self::assertSame(
            $this->connection->fetchFirstColumn("SELECT name || ' /' || slug FROM landing_pages WHERE type = 'region' ORDER BY name, slug"),
            $tiles->filter('a.home-region')->each(static fn (Crawler $link): string => $link->text().' '.$link->attr('href')),
        );
        $pictures = [];
        foreach ($tiles as $tile) {
            $tile = new Crawler($tile);
            $picture = $tile->filter('img[loading="lazy"][alt=""]');
            self::assertSame(1, preg_match('#/images/regions/([a-z-]+)-400-[^/ ]*\.webp$#', (string) $picture->attr('src'), $match), $tile->text());
            $pictures[ltrim((string) $tile->filter('a.home-region')->attr('href'), '/')] = $match[1];
        }
        // Zentralschweiz borrows the lake's picture; every other region shows its own.
        self::assertSame('vierwaldstaettersee', $pictures['zentralschweiz']);
        unset($pictures['zentralschweiz']);
        self::assertSame(array_keys($pictures), array_values($pictures));
        self::assertCount(37, $pictures);
        self::assertEqualsCanonicalizing(LandingPageView::ILLUSTRATED, array_values($pictures));

        // The kinds' look and arrows; the arrows page the list they name.
        self::assertCount(1, $crawler->filter('#regionen.home-tiles .home-row__list--eight#home-row-regions'));
        self::assertSame(
            [['Vorherige Regionen', 'home-row-regions'], ['Weitere Regionen', 'home-row-regions']],
            $crawler->filter('#regionen .home-row__nav > button[type="button"]')->extract(['aria-label', 'aria-controls']),
        );
    }

    public function test_every_illustrated_region_has_both_picture_files(): void
    {
        foreach (LandingPageView::ILLUSTRATED as $slug) {
            self::assertFileExists(\dirname(__DIR__, 3).'/assets/images/regions/'.$slug.'.webp');
            self::assertFileExists(\dirname(__DIR__, 3).'/assets/images/regions/'.$slug.'-400.webp');
        }
    }

    public function test_a_region_without_an_illustration_keeps_its_link_under_the_map_picture(): void
    {
        $this->connection->executeStatement("UPDATE regions SET slug = 'ohne-bild' WHERE slug = 'wallis'");

        $tile = $this->get('/')->filter('#regionen a.home-region[href="/wallis"]')->closest('.card--tile');

        self::assertInstanceOf(Crawler::class, $tile);
        self::assertSame('Wallis', $tile->text());
        self::assertStringContainsString('/images/teasers/karte-', (string) $tile->filter('img')->attr('src'));
    }

    public function test_with_no_published_venue_the_frame_form_and_text_stay(): void
    {
        $this->inCanton(Canton::ZH, 5, VenueStatus::Unpublished);

        $crawler = $this->get('/');

        self::assertCount(0, $crawler->filter('.home-spotlight'));
        self::assertCount(1, $crawler->filter('.home-hero'));
        self::assertCount(0, $crawler->filter('.home-hero img'));
        self::assertCount(0, $crawler->filter('[fetchpriority]'));
        self::assertCount(0, $crawler->filter('meta[property="og:image"]'));
        self::assertCount(1, $crawler->filter('form.home-search'));
        self::assertCount(2, $crawler->filter('.home-about__text p'));
    }

    public function test_with_no_published_venue_the_kind_panel_keeps_its_ten_kinds_and_the_hubs_stay(): void
    {
        $this->inCanton(Canton::ZH, 4, VenueStatus::Unpublished);

        $crawler = $this->get('/');

        self::assertCount(11, $crawler->filter('#regionen a.home-region'));
        self::assertCount(11, $crawler->filter('.home-search input[name="kind"]'));
    }

    public function test_fewer_than_three_venues_fill_what_they_can(): void
    {
        $this->inCanton(Canton::ZH, 2);

        self::assertCount(2, $this->get('/')->filter('.home-spotlight .card'));
    }

    public function test_a_spotlight_venue_with_no_town_and_no_photo_still_renders(): void
    {
        DetailVenues::inCantonOnly();
        $this->flush();

        $crawler = $this->get('/');

        self::assertSame('Scheune Nur Kanton', $crawler->filter('.home-spotlight .card__link')->text());
        self::assertCount(1, $crawler->filter('.home-spotlight .card__placeholder'));
        self::assertCount(0, $crawler->filter('.home-hero img'));
    }

    public function test_a_query_string_keeps_the_page_and_its_canonical(): void
    {
        $crawler = $this->get('/?canton=zh');

        self::assertSame('http://localhost/', $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertCount(0, $crawler->filter('meta[name="robots"]'));
    }

    public function test_the_page_runs_eighteen_queries_warm_and_twenty_two_cold(): void
    {
        // A castle, so one row has a card and the rows' photo query runs.
        foreach ($this->withKind($this->inCanton(Canton::ZH, 5), VenueKind::Castle) as $venue) {
            $this->photos($venue, 1);
        }
        $this->flush();
        // The tiles' photos (#94) cost one query more once services.yaml has an entry.
        $this->configureTilePhotos([]);
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        // #26: on an empty pool the first hit adds four statements: begin, try-lock, the SELECT, commit.
        $holder->reset();
        $this->get('/');
        self::assertCount(22, $holder->getData()['default'] ?? []);

        $blocks = self::getContainer()->get(ContentBlocks::class);
        self::assertInstanceOf(ContentBlocks::class, $blocks);
        $blocks->refresh();

        // The hero's venue count, cards, their photos, the hero's hash and the hub landing pages (#72 dropped the cantons with a venue);
        // for the rows their pages, the terms, nine selections and the photos (a missing page would cost one less); the guides.
        $holder->reset();
        $this->get('/');
        self::assertCount(18, $holder->getData()['default'] ?? []);
    }

    private function inEveryRegion(Venue $venue): void
    {
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source) SELECT :venue, id, 'rule' FROM regions",
            ['venue' => $venue->id()],
        );
    }

    /**
     * The head shows no photo since the hero went: the configured photo (or the first card's) is only what a shared
     * link shows.
     */
    private function assertShareImageWithoutHeroPhoto(Crawler $crawler, string $photoId): void
    {
        self::assertCount(0, $crawler->filter('.home-hero__media'));
        self::assertCount(0, $crawler->filter('.home-hero img'));
        self::assertStringContainsString('/'.$photoId.'-', (string) $crawler->filter('meta[property="og:image"]')->attr('content'));
    }

    /**
     * Before the first request: a service that exists cannot be replaced.
     *
     * @param array<string, string> $hashes
     */
    private function configureTilePhotos(array $hashes): void
    {
        $locale = self::getContainer()->get(EnabledLocale::class);
        self::assertInstanceOf(EnabledLocale::class, $locale);
        self::getContainer()->set(HomeTilePhotosQuery::class, new HomeTilePhotosQuery($this->connection, $locale, $hashes));
    }

    private function photos(Venue $venue, int $count): void
    {
        for ($position = 1; $position <= $count; ++$position) {
            VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position]);
        }
    }

    private function flush(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $em->flush();
    }

    private function storeText(): void
    {
        $this->connection->insert('content_blocks', ['key' => 'home.text', 'locale' => 'de', 'body_markdown' => self::STAFF_TEXT, 'updated_at' => '2026-10-31 08:00:00+00']);
        $blocks = self::getContainer()->get(ContentBlocks::class);
        self::assertInstanceOf(ContentBlocks::class, $blocks);
        $blocks->refresh();
    }

    private function get(string $uri): Crawler
    {
        $crawler = $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful();

        return $crawler;
    }
}
