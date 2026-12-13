<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\ValueObject\Canton;
use App\Search\ReadModel\ListingQuery;
use App\Shared\ReadModel\ContentBlocks;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Cms\ResetsContentBlocks;
use App\Tests\Support\Search\LandingFixtures;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The "weitere Filter" slot (#12, FI-4): overlay, per-value hiding, pill and live-count contract.
 * Every test builds its own venues, because not every DemoStory code has a venue. The client
 * shares the test's connection (no reboot), so they are visible and rolled back afterwards.
 */
final class MoreFilterTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use LandingFixtures;
    use ResetsContentBlocks;

    private KernelBrowser $client;
    private Connection $connection;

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
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function filterGroups(): iterable
    {
        yield 'q' => ['q=Seeblick', '#filter-more-q[value="Seeblick"]'];
        yield 'setting' => ['setting[]=lake', '#filter-more-setting-lake[checked]'];
        yield 'access' => ['access[]=station', '#filter-more-access-station[checked]'];
        yield 'kind' => ['kind[]=castle', '#filter-more-kind-castle[checked]'];
        yield 'style' => ['style[]=rustic', '#filter-more-style-rustic[checked]'];
        yield 'surroundings' => ['surroundings[]=garden', '#filter-more-surroundings-garden[checked]'];
        yield 'dining' => ['dining[]=vegan', '#filter-more-dining-vegan[checked]'];
    }

    #[DataProvider('filterGroups')]
    public function test_each_group_filters_and_renders_its_state(string $query, string $control): void
    {
        $this->everyFilterVenue('Schloss Seeblick');
        $this->venue(['name' => 'Remise Anderswo']);

        $crawler = $this->get('/locations?'.$query);

        self::assertSame(['Schloss Seeblick'], $this->names($crawler));
        self::assertCount(1, $crawler->filter($control));
        self::assertSame(['weitere Filter (1)'], $this->chips($crawler));
    }

    public function test_values_hide_one_by_one(): void
    {
        $this->terms($this->venue(), [[TermGroup::Setting, 'lake'], [TermGroup::Dining, 'vegan']]);

        $crawler = $this->get('/locations');

        self::assertCount(1, $crawler->filter('#filter-more-setting-lake'));
        self::assertCount(0, $crawler->filter('#filter-more-setting-river'));
        self::assertCount(1, $crawler->filter('#filter-more-dining-vegan'));
        self::assertCount(0, $crawler->filter('#filter-more-dining-halal'));
    }

    public function test_access_needs_a_venue_within_the_threshold(): void
    {
        $this->venue([], static fn (Venue $venue) => $venue->changeDistances('1.5', 'Bahnhof', null, null, null, null));
        self::assertCount(0, $this->get('/locations')->filter('#filter-more-access-station'));

        $this->venue([], static fn (Venue $venue) => $venue->changeDistances('0.9', 'Bahnhof', null, null, null, null));
        self::assertCount(1, $this->get('/locations')->filter('#filter-more-access-station'));
    }

    public function test_room_facts_and_removed_groups_make_no_control(): void
    {
        // #78: rooms, area, height, infra, furniture and tech are no filters any more, even with data.
        // The group furniture itself is gone since #83.
        $venue = $this->venue([], static fn (Venue $venue) => $venue->summariseRooms(3, 150));
        $this->terms($venue, [
            [TermGroup::Infrastructure, 'wifi'],
            [TermGroup::Technology, 'sound_system'],
            [TermGroup::Surroundings, 'terrace'],
        ]);

        $crawler = $this->get('/locations');

        self::assertCount(0, $crawler->filter('#filter-more select'));
        self::assertCount(0, $crawler->filter('#filter-more input[name="infra[]"], #filter-more input[name="furniture[]"], #filter-more input[name="tech[]"]'));
        self::assertCount(0, $crawler->filter('#filter-more-surroundings-terrace'), 'Only Garten is a surroundings filter.');
        $this->assertOnlyTheNameField($crawler);
    }

    public function test_a_section_without_data_disappears_with_its_legend(): void
    {
        $this->terms($this->venue(), [[TermGroup::Dining, 'vegan']]);

        $crawler = $this->get('/locations');

        self::assertSame(['Ernährung'], $crawler->filter('#filter-more legend')->each(static fn (Crawler $legend): string => $legend->text()));
        self::assertCount(2, $crawler->filter('.filter-more__group'), 'A rule never stands alone: Name and one group.');
    }

    public function test_an_active_value_without_data_stays_and_is_no_hidden_input(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?dining[]=halal');

        self::assertCount(1, $crawler->filter('#filter-more-dining-halal[checked]'));
        self::assertSame(['weitere Filter (1)'], $this->chips($crawler));
        self::assertCount(0, $crawler->filter('#filter-more input[type="hidden"]'));
    }

    public function test_an_active_access_and_garden_without_data_stay(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?access[]=station&surroundings[]=garden');

        self::assertCount(1, $crawler->filter('#filter-more-access-station[checked]'));
        self::assertSame('ÖV-Anbindung', $crawler->filter('label[for="filter-more-access-station"]')->text());
        self::assertCount(1, $crawler->filter('#filter-more-surroundings-garden[checked]'));
        self::assertSame(['weitere Filter (2)'], $this->chips($crawler));
    }

    public function test_with_no_filter_data_only_the_name_field_shows(): void
    {
        $this->venue();

        $this->assertOnlyTheNameField($this->get('/locations'));
    }

    public function test_with_no_venues_at_all_only_the_name_field_shows(): void
    {
        $this->assertOnlyTheNameField($this->get('/locations'));
    }

    public function test_a_value_comes_back_when_a_venue_has_it(): void
    {
        $venue = $this->venue();
        self::assertCount(0, $this->get('/locations')->filter('#filter-more-setting-lake'));

        $this->terms($venue, [[TermGroup::Setting, 'lake']]);

        self::assertCount(1, $this->get('/locations')->filter('#filter-more-setting-lake'));
    }

    public function test_all_thirteen_kinds_are_flat_chips_in_vocabulary_order(): void
    {
        // In reverse, so the order is the vocabulary's and not the venues'.
        foreach (array_reverse(VenueKind::cases()) as $kind) {
            $this->venue([], static fn (Venue $venue) => $venue->changeMainKind($kind));
        }

        $crawler = $this->get('/locations');

        self::assertSame(
            array_map(static fn (VenueKind $kind): string => $kind->value, VenueKind::cases()),
            $crawler->filter('#filter-more fieldset > .filter-more__chips input[name="kind[]"]')->each(static fn (Crawler $input): string => (string) $input->attr('value')),
        );
        self::assertSame('Schloss & Burg', $crawler->filter('label[for="filter-more-kind-castle"]')->text());
        self::assertCount(0, $crawler->filter('#filter-more details'), 'No expander: every kind is a flat chip.');
        self::assertCount(0, $crawler->filter('#filter-more summary'));
        self::assertCount(0, $crawler->filter('#filter-more input[name="building[]"]'));
    }

    public function test_a_kind_chip_shows_for_a_haupt_art_and_for_a_further_kind(): void
    {
        $venue = $this->venue([], static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Hotel));
        $this->terms($venue, [[TermGroup::Kind, 'winery']]);

        $crawler = $this->get('/locations');

        self::assertSame(
            ['hotel', 'winery'],
            $crawler->filter('#filter-more input[name="kind[]"]')->each(static fn (Crawler $input): string => (string) $input->attr('value')),
        );
    }

    public function test_a_kind_finds_the_haupt_art_and_the_further_kinds(): void
    {
        $this->venue(['name' => 'Schloss Hauptart'], static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle));
        $further = $this->venue(['name' => 'Hotel mit Schloss'], static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Hotel));
        $this->terms($further, [[TermGroup::Kind, 'castle']]);
        $this->venue(['name' => 'Remise Anderswo'], static fn (Venue $venue) => $venue->changeMainKind(VenueKind::FarmBarn));

        $crawler = $this->get('/locations?kind[]=castle');

        $names = $this->names($crawler);
        sort($names);
        self::assertSame(['Hotel mit Schloss', 'Schloss Hauptart'], $names);
        self::assertCount(1, $crawler->filter('#filter-more-kind-castle[checked]'));
        self::assertCount(0, $crawler->filter('#filter-more-kind-hotel[checked]'));
    }

    public function test_the_stil_chips_follow_the_kinds_in_vocabulary_order(): void
    {
        $venue = $this->venue([], static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Villa));
        $this->terms($venue, [[TermGroup::Style, 'vintage'], [TermGroup::Style, 'romantic']]);

        $crawler = $this->get('/locations');

        self::assertSame(['Art', 'Stil'], $crawler->filter('.filter-more__group--kinds legend')->each(static fn (Crawler $legend): string => $legend->text()));
        self::assertSame(
            ['romantic', 'vintage'],
            $crawler->filter('.filter-more__group--kinds input[name="style[]"]')->each(static fn (Crawler $input): string => (string) $input->attr('value')),
        );
        self::assertSame('Romantisch', $crawler->filter('label[for="filter-more-style-romantic"]')->text());
        self::assertCount(0, $crawler->filter('#filter-more-style-modern'), 'A style no venue has is no chip.');
    }

    public function test_two_styles_widen_the_result(): void
    {
        $rustic = $this->venue(['name' => 'Scheune Rustikal']);
        $this->terms($rustic, [[TermGroup::Style, 'rustic']]);
        $modern = $this->venue(['name' => 'Loft Modern']);
        $this->terms($modern, [[TermGroup::Style, 'modern']]);
        $this->venue(['name' => 'Remise Anderswo']);

        self::assertSame(['Scheune Rustikal'], $this->names($this->get('/locations?style[]=rustic')));

        $crawler = $this->get('/locations?style[]=rustic&style[]=modern');

        $names = $this->names($crawler);
        sort($names);
        self::assertSame(['Loft Modern', 'Scheune Rustikal'], $names);
        self::assertCount(2, $crawler->filter('#filter-more input[name="style[]"][checked]'));
        self::assertSame(['weitere Filter (1)'], $this->chips($crawler), 'The pill counts params, not values.');
    }

    public function test_an_active_style_without_data_stays_and_is_no_hidden_input(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?style[]=boho&kind[]=ship');

        self::assertCount(1, $crawler->filter('#filter-more-style-boho[checked]'));
        self::assertCount(1, $crawler->filter('#filter-more-kind-ship[checked]'));
        self::assertSame(['weitere Filter (2)'], $this->chips($crawler));
        self::assertSame('/locations', $crawler->filter('.chip--more a')->attr('href'));
        self::assertCount(0, $crawler->filter('#filter-more input[type="hidden"]'));
    }

    public function test_an_old_building_parameter_is_ignored(): void
    {
        $this->venue(['name' => 'Schloss Seeblick'], static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle));
        $this->venue(['name' => 'Remise Anderswo'], static fn (Venue $venue) => $venue->changeMainKind(VenueKind::FarmBarn));

        $crawler = $this->get('/locations?building[]=castle');

        self::assertCount(2, $this->names($crawler));
        self::assertSame([], $this->chips($crawler));
        self::assertCount(0, $crawler->filter('#filter-more input[name="building[]"]'));
        self::assertCount(0, $crawler->filter('#filter-more input[checked]'));
    }

    public function test_the_sixth_lage_tile_has_its_icon(): void
    {
        $this->terms($this->venue(), array_map(
            static fn (string $code): array => [TermGroup::Setting, $code],
            ['river', 'lake', 'countryside', 'mountains', 'city', 'forest'],
        ));

        $crawler = $this->get('/locations');

        self::assertCount(6, $crawler->filter('.filter-more__group--location input[name="setting[]"]'));
        self::assertSame('Im Wald', $crawler->filter('label[for="filter-more-setting-forest"]')->text());
        self::assertCount(1, $crawler->filter('label[for="filter-more-setting-forest"] use[href$="#tree-pine"]'));
    }

    public function test_groups_name_their_layout(): void
    {
        $this->everyFilterVenue('Seehaus');

        $crawler = $this->get('/locations');

        self::assertCount(2, $crawler->filter('.filter-more__group--location .filter-more__tiles'));
        self::assertCount(2, $crawler->filter('.filter-more__group--kinds .filter-more__chips'));
        self::assertCount(2, $crawler->filter('.filter-more__group--properties .filter-more__chips'));
        self::assertCount(0, $crawler->filter('.filter-more__group--rooms'));
    }

    public function test_the_pill_counts_params_and_replaces_the_trigger(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?setting[]=lake&setting[]=river&dining[]=vegan');

        self::assertSame(['weitere Filter (2)'], $this->chips($crawler));
        self::assertSame('weitere Filter (2)', $crawler->filter('.filter-bar .chip button[popovertarget="filter-more"]')->text());
        self::assertCount(1, $crawler->filter('.filter-bar [popovertarget="filter-more"]:not([popovertargetaction])'));
        self::assertSame('/locations', $crawler->filter('.chip--more a')->attr('href'));
        self::assertSame('Weitere Filter entfernen', $crawler->filter('.chip--more a')->attr('aria-label'));
    }

    public function test_the_pill_leaves_the_other_slots_alone(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?canton=zh&guests=100&setting[]=lake');

        self::assertSame(['Zürich', 'bis 100 Gäste', 'weitere Filter (1)'], $this->chips($crawler));
        self::assertSame('/locations?canton=zh&guests=100', $crawler->filter('.chip--more a')->attr('href'));
    }

    public function test_the_form_carries_the_other_slots_and_never_the_page(): void
    {
        // In band 100 (51–100, #51), so `guests=100&page=2` exists.
        for ($i = 0; $i <= ListingQuery::PER_PAGE; ++$i) {
            $this->venue(['capacityMax' => 100]);
        }

        $crawler = $this->get('/locations?guests=100&setting[]=lake&page=1');
        self::assertSame(['guests' => '100'], $this->hiddenState($crawler));

        $crawler = $this->get('/locations?guests=100&page=2');
        self::assertSame(['guests' => '100'], $this->hiddenState($crawler));
    }

    public function test_the_live_count_and_overlay_form_contract(): void
    {
        $this->venue();

        $crawler = $this->get('/locations');

        $form = $crawler->filter('form#filter-more-form[data-live-count][data-overlay-form]');
        self::assertCount(1, $form);
        self::assertSame('/_search/count?', $form->attr('data-live-count-url'));
        self::assertSame('/locations', $form->attr('action'));
        self::assertSame('off', $form->attr('autocomplete'));
        $button = $crawler->filter('#filter-more .overlay__footer button[form="filter-more-form"][data-live-count-label]');
        self::assertSame('Keine Resultate', $button->attr('data-count-zero'));
        self::assertSame('1 Resultat anzeigen', $button->attr('data-count-one'));
        self::assertSame('%n Resultate anzeigen', $button->attr('data-count-other'));
        self::assertSame('Filter löschen', $crawler->filter('#filter-more a[data-overlay-clear]')->text());
        self::assertCount(1, $crawler->filter('script[src*="overlay-form"]'));
    }

    public function test_with_every_section_on_the_bar_stays_clean_and_the_page_public(): void
    {
        $this->everyFilterVenue('Schloss Seeblick');

        $crawler = $this->get('/locations');

        self::assertSame(
            ['Lage', 'Erreichbarkeit', 'Art', 'Stil', 'Umgebung', 'Ernährung'],
            $crawler->filter('#filter-more legend')->each(static fn (Crawler $legend): string => $legend->text()),
        );
        self::assertSame('Wähle weitere Filter und Möglichkeiten', $crawler->filter('#filter-more-title')->text());
        self::assertStringNotContainsString('Karte', $crawler->filter('.filter-bar')->text());
        self::assertCount(0, $crawler->filter('[style]'));
        $response = $this->client->getResponse();
        self::assertTrue($response->headers->getCacheControlDirective('public'));
        self::assertSame([], $response->headers->getCookies());
    }

    public function test_the_listing_page_runs_six_queries(): void
    {
        $this->venue();

        // Cards, photos, count, known terms, filter flags, filter terms (#66 dropped the landing pages' lookup).
        self::assertSame(6, $this->queriesOf('/locations'));
    }

    public function test_a_cold_content_block_snapshot_adds_its_fill(): void
    {
        $this->venue();
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        // #26: on an empty pool the first listing hit adds four statements to the six: begin, try-lock, the SELECT, commit.
        $holder->reset();
        $this->get('/locations');
        self::assertCount(10, $holder->getData()['default'] ?? []);

        $holder->reset();
        $this->get('/locations');
        self::assertCount(6, $holder->getData()['default'] ?? [], 'The next hit reads the stored snapshot.');
    }

    public function test_a_canton_filter_runs_six_queries(): void
    {
        $this->inCanton(Canton::ZH, 5);

        self::assertSame(6, $this->queriesOf('/locations?canton=zh'));
    }

    public function test_a_kind_filter_runs_six_queries(): void
    {
        $this->withKind($this->inCanton(Canton::ZH, 5), VenueKind::Castle);

        self::assertSame(6, $this->queriesOf('/locations?kind[]=castle'));
    }

    public function test_a_town_filter_runs_seven_queries(): void
    {
        $this->inTown('Stäfa', 5);

        // The six, plus selected_place() for the town's `place` (#10's chip and form).
        self::assertSame(7, $this->queriesOf('/locations?place='.$this->town('Stäfa')->id().'&radius=0'));
    }

    public function test_a_region_filter_runs_seven_queries(): void
    {
        $venue = $this->venue();
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, 'rule', TRUE FROM regions WHERE slug = 'zuerich'",
            ['venue' => $venue->id()],
        );

        // The six, plus region_name() for the region's chip (#78, P5).
        self::assertSame(7, $this->queriesOf('/locations?region=zuerich'));
    }

    private function assertOnlyTheNameField(Crawler $crawler): void
    {
        self::assertCount(0, $crawler->filter('#filter-more fieldset'));
        self::assertCount(1, $crawler->filter('.filter-more__group'), 'No rule renders.');
        self::assertCount(1, $crawler->filter('#filter-more-q[placeholder="Name eingeben"]'));
        self::assertSame('Suche eine konkrete Location', $crawler->filter('label[for="filter-more-q"]:not(.visually-hidden)')->text());
        self::assertSame('weitere Filter +', $crawler->filter('.filter-bar [popovertarget="filter-more"]:not([popovertargetaction])')->text());
        self::assertCount(1, $crawler->filter('#filter-more .overlay__footer button[form="filter-more-form"]'));
        self::assertCount(1, $crawler->filter('#filter-more a[data-overlay-clear]'));
    }

    /**
     * The queries of one request with a warm content-block snapshot (#26), as in production
     * after the first hit; test_a_cold_content_block_snapshot_adds_its_fill pins a cold pool's cost.
     */
    private function queriesOf(string $uri): int
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);
        $blocks = self::getContainer()->get(ContentBlocks::class);
        self::assertInstanceOf(ContentBlocks::class, $blocks);
        $blocks->refresh();

        $holder->reset();
        $this->get($uri);

        return \count($holder->getData()['default'] ?? []);
    }

    private function get(string $uri): Crawler
    {
        $crawler = $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return list<string>
     */
    private function chips(Crawler $crawler): array
    {
        return $crawler->filter('.filter-bar .chip')->each(static fn (Crawler $chip): string => $chip->text());
    }

    /**
     * @return list<string>
     */
    private function names(Crawler $crawler): array
    {
        return $crawler->filter('.card__link')->each(static fn (Crawler $link): string => $link->text());
    }

    /**
     * @return array<string, string>
     */
    private function hiddenState(Crawler $crawler): array
    {
        $state = [];
        foreach ($crawler->filter('#filter-more input[type="hidden"]') as $input) {
            \assert($input instanceof \DOMElement);
            $state[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        return $state;
    }

    /**
     * A published venue with a German translation.
     *
     * @param array<string, mixed>         $attributes
     * @param (callable(Venue): void)|null $change     applied before the venue is stored
     */
    private function venue(array $attributes = [], ?callable $change = null): Venue
    {
        $factory = VenueFactory::new();
        $venue = (null === $change ? $factory : $factory->afterInstantiate($change(...)))->create($attributes);
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    /**
     * A venue that matches one value of every group, so every section renders.
     */
    private function everyFilterVenue(string $name): void
    {
        $venue = $this->venue(['name' => $name], static fn (Venue $venue) => $venue->changeDistances('0.5', 'Bahnhof', '5.0', null, '20.0', null));
        $this->terms($venue, [
            [TermGroup::Setting, 'lake'],
            [TermGroup::Kind, 'castle'],
            [TermGroup::Style, 'rustic'],
            [TermGroup::Surroundings, 'garden'],
            [TermGroup::Dining, 'vegan'],
        ]);
    }

    /**
     * @param list<array{TermGroup, string}> $terms
     */
    private function terms(Venue $venue, array $terms): void
    {
        foreach ($terms as [$group, $code]) {
            VenueTermFactory::new()->term($group, $code)->create(['venue' => $venue]);
        }
    }
}
