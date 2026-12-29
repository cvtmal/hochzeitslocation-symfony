<?php

declare(strict_types=1);

namespace App\Tests\Application\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueTranslation;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The owner's facts on the listing (#33, FI-7, LP-7, #78): the wedding group of the "weitere Filter"
 * overlay with the «Ausstattung» sheet's column-E labels, and the card tags. Set up like MoreFilterTest: own venues, the test's connection,
 * rolled back afterwards.
 */
final class WeddingFilterTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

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
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function filterParams(): iterable
    {
        yield 'price' => ['price[]=moderate', '#filter-more-price-moderate[checked]'];
        yield 'ceremony' => ['ceremony[]=chapel', '#filter-more-ceremony-chapel[checked]'];
        yield 'amenity' => ['amenity[]=overnight', '#filter-more-amenity-overnight[checked]'];
        yield 'catering alias' => ['amenity[]=external_caterers', '#filter-more-amenity-external_caterers[checked]'];
        yield 'usage' => ['usage[]=exclusive', '#filter-more-usage-exclusive[checked]'];
        yield 'curfew' => ['curfew=none', '#filter-more-curfew-none[checked]'];
        yield 'party' => ['party=1', '#filter-more-party-1[checked]'];
        yield 'kids' => ['kids=1', '#filter-more-kids-1[checked]'];
        yield 'menu' => ['menu=100', '#filter-more-menu option[value="100"][selected]'];
    }

    #[DataProvider('filterParams')]
    public function test_each_param_filters_and_renders_its_control_ticked(string $query, string $control): void
    {
        $this->weddingVenue('Schloss Seeblick');
        $this->venue(['name' => 'Remise Anderswo'], static function (Venue $venue): void {
            $venue->changePrices(null, null, 150_00, null, null, null);
            $venue->describePartyRules(PartyAllowed::No, true, null, null);
        });

        $crawler = $this->get('/locations?'.$query);

        self::assertSame(['Schloss Seeblick'], $this->names($crawler));
        self::assertCount(1, $crawler->filter($control));
        self::assertSame(['Filter (1)'], $this->chips($crawler));
    }

    public function test_values_hide_one_by_one(): void
    {
        $venue = $this->venue([], static function (Venue $venue): void {
            $venue->changePackage(Package::Standard, null);
            $venue->changePriceLevel(PriceLevel::Moderate);
        });
        $this->terms($venue, [[TermGroup::Ceremony, 'chapel'], [TermGroup::Amenity, 'overnight']]);
        $this->venue([], static function (Venue $venue): void {
            $venue->changePackage(Package::Standard, null);
            $venue->changePriceLevel(PriceLevel::Medium);
        });
        $this->venue([], static fn (Venue $venue) => $venue->changePriceLevel(PriceLevel::Exclusive)); // Gratis: shows no prices (D-035)

        $crawler = $this->get('/locations');

        self::assertSame(['moderate', 'medium'], $this->values($crawler, 'price[]'));
        self::assertSame(['chapel'], $this->values($crawler, 'ceremony[]'));
        self::assertSame(['overnight'], $this->values($crawler, 'amenity[]'));
        self::assertSame([], $this->values($crawler, 'usage[]'));
        self::assertSame([], $this->values($crawler, 'curfew'));
        self::assertSame([], $this->values($crawler, 'party'));
        self::assertSame([], $this->values($crawler, 'kids'));
        self::assertCount(0, $crawler->filter('#filter-more-menu'));
        self::assertSame(['Wo möchtest du feiern?', 'Anzahl Gäste', 'Preisniveau', 'Trauung', 'Feier und Ausstattung'], $this->legends($crawler->filter('#filter-more')));
    }

    public function test_a_curfew_only_shows_for_a_venue_that_stated_none(): void
    {
        $this->venue([], static fn (Venue $venue) => $venue->describePartyRules(null, true, null, null));
        $this->venue();
        self::assertCount(0, $this->get('/locations')->filter('#filter-more-curfew-none'));

        $this->venue([], static fn (Venue $venue) => $venue->describePartyRules(null, false, null, null));
        $crawler = $this->get('/locations');

        self::assertCount(1, $crawler->filter('#filter-more-curfew-none'));
        self::assertSame('open end', $crawler->filter('label[for="filter-more-curfew-none"]')->text());
        self::assertSame(['Wo möchtest du feiern?', 'Anzahl Gäste', 'Feier und Ausstattung'], $this->legends($crawler->filter('#filter-more')));
    }

    public function test_without_facts_the_group_is_absent_and_only_the_name_shows(): void
    {
        // Facts without a control: the price level of a Gratis venue (D-035), no party, codes that do not filter.
        $venue = $this->venue([], static function (Venue $venue): void {
            $venue->changePriceLevel(PriceLevel::Medium);
            $venue->describePartyRules(PartyAllowed::No, null, null, null);
        });
        $this->terms($venue, [[TermGroup::Amenity, 'tent'], [TermGroup::Usage, 'multiple_weddings'], [TermGroup::Dining, 'gluten_free']]);

        $crawler = $this->get('/locations');

        self::assertSame(['Wo möchtest du feiern?', 'Anzahl Gäste'], $this->legends($crawler->filter('#filter-more')), 'No empty section renders.');
        self::assertCount(1, $crawler->filter('#filter-more-q'));
    }

    public function test_active_values_without_data_stay_ticked_and_are_no_hidden_inputs(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?price[]=moderate&curfew=none&ceremony[]=chapel&amenity[]=overnight&party=1&kids=1&menu=100');

        foreach (['price-moderate', 'curfew-none', 'ceremony-chapel', 'amenity-overnight', 'party-1', 'kids-1'] as $id) {
            self::assertCount(1, $crawler->filter('#filter-more-'.$id.'[checked]'), $id);
        }
        self::assertCount(1, $crawler->filter('#filter-more-menu option[value="100"][selected]'));
        self::assertSame([], $this->names($crawler));
        self::assertCount(0, $crawler->filter('#filter-more input[type="hidden"][name]:not([data-where-place])'));
        self::assertSame(['Filter (7)'], $this->chips($crawler));
    }

    public function test_a_menu_price_off_the_steps_still_filters_and_selects_nothing(): void
    {
        $menu = static fn (int $rappen): \Closure => static function (Venue $venue) use ($rappen): void {
            $venue->changePackage(Package::Standard, null); // a Gratis venue shows no menu price (D-035)
            $venue->changePrices(null, null, $rappen, null, null, null);
        };
        $this->venue(['name' => 'Gut Günstig'], $menu(105_00));
        $this->venue(['name' => 'Schloss Teuer'], $menu(115_00));

        $crawler = $this->get('/locations?menu=110');

        self::assertSame(['Gut Günstig'], $this->names($crawler));
        self::assertCount(1, $crawler->filter('#filter-more-menu'));
        self::assertCount(0, $crawler->filter('#filter-more-menu option[selected]'));
        self::assertSame(['Filter (1)'], $this->chips($crawler));
    }

    public function test_codes_without_a_control_change_neither_results_nor_the_pill(): void
    {
        $venue = $this->venue(['name' => 'Schloss Seeblick']);
        $this->terms($venue, [[TermGroup::Amenity, 'tent'], [TermGroup::Usage, 'multiple_weddings']]);
        $this->venue(['name' => 'Remise Anderswo']);

        $crawler = $this->get('/locations?amenity[]=tent&usage[]=multiple_weddings');

        self::assertCount(2, $crawler->filter('.card'));
        self::assertSame([], $this->chips($crawler));
        self::assertCount(0, $crawler->filter('#filter-more-amenity-tent, #filter-more-usage-multiple_weddings'));
        self::assertSame('/locations', $crawler->filter('#filter-more a[data-overlay-clear]')->attr('href'));
    }

    public function test_the_sections_stand_in_the_order_couples_search_in(): void
    {
        $venue = $this->weddingVenue('Schloss Seeblick');
        $this->terms($venue, [[TermGroup::Setting, 'lake'], [TermGroup::Dining, 'vegan']]);

        $crawler = $this->get('/locations');

        self::assertSame(
            ['Wo möchtest du feiern?', 'Anzahl Gäste', 'Umgebung', 'Preisniveau', 'Trauung', 'Feier und Ausstattung', 'Ernährung'],
            $this->legends($crawler->filter('#filter-more')),
        );
        self::assertCount(1, $crawler->filter('#filter-more-form > details > .filter-more__section')->last()->filter('#filter-more-q'));
    }

    public function test_the_feier_section_orders_curfew_party_usage_amenities_kids_then_the_menu(): void
    {
        $venue = $this->weddingVenue('Schloss Seeblick');
        $this->terms($venue, [[TermGroup::Amenity, 'dogs_allowed'], [TermGroup::Amenity, 'wheelchair_access'], [TermGroup::Amenity, 'dance_floor']]);
        $this->venue([], static fn (Venue $venue) => $venue->changePriceLevel(PriceLevel::Exclusive));

        $crawler = $this->get('/locations');

        $feier = $crawler->filter('#filter-more fieldset')->last();
        self::assertSame('Feier und Ausstattung', $feier->filter('legend')->text());
        self::assertSame(
            ['curfew=none', 'party=1', 'usage[]=exclusive', 'amenity[]=overnight', 'amenity[]=dance_floor', 'amenity[]=external_caterers', 'amenity[]=wheelchair_access', 'amenity[]=dogs_allowed', 'kids=1'],
            $feier->filter('input')->each(
                static fn (Crawler $input): string => $input->attr('name').'='.$input->attr('value'),
            ),
        );
        self::assertCount(1, $feier->filter('.filter-more__chips + .filter-more__selects select#filter-more-menu'));
        self::assertSame(['günstig'], $crawler->filter('#filter-more input[name="price[]"] + label')->each(
            static fn (Crawler $label): string => $label->text(),
        ));
    }

    public function test_the_controls_carry_the_column_e_labels(): void
    {
        $venue = $this->weddingVenue('Schloss Seeblick');
        $this->terms($venue, [
            [TermGroup::Ceremony, 'free_ceremony'], [TermGroup::Ceremony, 'free_ceremony_outdoor'],
            [TermGroup::Amenity, 'dance_floor'], [TermGroup::Amenity, 'dogs_allowed'],
        ]);

        $crawler = $this->get('/locations');

        $labels = [
            'price-moderate' => 'günstig',
            'ceremony-free_ceremony' => 'freie Trauung möglich',
            'curfew-none' => 'open end',
            'party-1' => 'Party möglich',
            'usage-exclusive' => 'exklusiv',
            'amenity-overnight' => 'mit Übernachtung',
            'amenity-external_caterers' => 'eigener Caterer erlaubt',
            'kids-1' => 'kinderfreundlich',
        ];
        foreach ($labels as $id => $label) {
            self::assertSame($label, $crawler->filter('label[for="filter-more-'.$id.'"]')->text(), $id);
        }
        self::assertSame('Tanzfläche', $crawler->filter('label[for="filter-more-amenity-dance_floor"]')->text(), 'A code without a column-E label keeps its term label.');
        self::assertSame('Freie Trauung draussen', $crawler->filter('label[for="filter-more-ceremony-free_ceremony_outdoor"]')->text());
        self::assertSame('Hund erlaubt', $crawler->filter('label[for="filter-more-amenity-dogs_allowed"]')->text());
        self::assertSame('Menü ab pro Gast', $crawler->filter('label[for="filter-more-menu"]')->text());
        self::assertSame(
            ['Menü ab pro Gast', 'bis CHF 80 pro Gast', 'bis CHF 100 pro Gast', 'bis CHF 120 pro Gast', 'bis CHF 150 pro Gast', 'bis CHF 200 pro Gast'],
            $crawler->filter('#filter-more-menu option')->each(static fn (Crawler $option): string => $option->text()),
        );
        self::assertSame(
            ['', '80', '100', '120', '150', '200'],
            $crawler->filter('#filter-more-menu option')->each(static fn (Crawler $option): string => (string) $option->attr('value')),
        );
    }

    public function test_the_three_price_levels_stand_from_cheap_to_exclusive_and_combine_with_or(): void
    {
        foreach (['Gut Günstig' => PriceLevel::Moderate, 'Hof Mittel' => PriceLevel::Medium, 'Villa Exklusiv' => PriceLevel::Exclusive] as $name => $level) {
            $this->venue(['name' => $name], static function (Venue $venue) use ($level): void {
                $venue->changePackage(Package::Standard, null);
                $venue->changePriceLevel($level);
            });
        }

        $crawler = $this->get('/locations?price[]=medium&price[]=exclusive');

        $names = $this->names($crawler);
        sort($names);
        self::assertSame(['Hof Mittel', 'Villa Exklusiv'], $names);
        self::assertSame(['Filter (1)'], $this->chips($crawler), 'The button counts params, not values.');
        self::assertSame(['günstig', 'mittel', 'exklusiv'], $crawler->filter('#filter-more input[name="price[]"] + label')->each(
            static fn (Crawler $label): string => $label->text(),
        ));
        self::assertSame(['medium', 'exclusive'], $crawler->filter('#filter-more input[name="price[]"][checked]')->each(
            static fn (Crawler $input): string => (string) $input->attr('value'),
        ));
    }

    public function test_external_caterers_lists_exactly_the_venues_that_allow_an_own_caterer(): void
    {
        // #83 (S110): the chip «eigener Caterer erlaubt» keeps its URL code and matches venues.catering.
        foreach (Catering::cases() as $catering) {
            $this->venue(['name' => 'Catering '.$catering->value], static fn (Venue $venue) => $venue->describeCatering($catering, null));
        }
        $this->venue(['name' => 'Catering unbekannt']);

        $crawler = $this->get('/locations?amenity[]=external_caterers');

        $names = $this->names($crawler);
        sort($names);
        self::assertSame(['Catering in_house_or_own', 'Catering own_only'], $names);
        self::assertCount(1, $crawler->filter('#filter-more-amenity-external_caterers[checked]'));
        self::assertSame('eigener Caterer erlaubt', $crawler->filter('label[for="filter-more-amenity-external_caterers"]')->text());
        self::assertSame(['Filter (1)'], $this->chips($crawler));
        $this->client->request('GET', '/_search/count?amenity[]=external_caterers');
        self::assertSame(['count' => 2], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    public function test_the_catering_chip_shows_only_with_an_own_caterer_venue(): void
    {
        $this->venue([], static fn (Venue $venue) => $venue->describeCatering(Catering::FixedPartner, null));
        $this->venue([], static fn (Venue $venue) => $venue->describeCatering(Catering::InHouse, null));
        self::assertSame([], $this->values($this->get('/locations'), 'amenity[]'));

        $this->venue([], static fn (Venue $venue) => $venue->describeCatering(Catering::OwnOnly, null));
        self::assertSame(['external_caterers'], $this->values($this->get('/locations'), 'amenity[]'));
    }

    public function test_free_ceremony_means_indoors_or_outdoors(): void
    {
        $outdoors = $this->weddingVenue('Garten Draussen');
        $this->terms($outdoors, [[TermGroup::Ceremony, 'free_ceremony_outdoor']]);
        $indoors = $this->weddingVenue('Saal Drinnen');
        $this->terms($indoors, [[TermGroup::Ceremony, 'free_ceremony']]);

        $crawler = $this->get('/locations');
        self::assertSame(['free_ceremony', 'chapel', 'free_ceremony_outdoor'], $this->values($crawler, 'ceremony[]'), 'Vocabulary order.');

        self::assertSame(2, $this->get('/locations?ceremony[]=free_ceremony')->filter('.card')->count());
        $outdoorOnly = $this->get('/locations?ceremony[]=free_ceremony_outdoor');
        self::assertSame(['Garten Draussen'], $outdoorOnly->filter('.card__link')->each(static fn (Crawler $a): string => $a->text()));
        self::assertCount(1, $outdoorOnly->filter('#filter-more-ceremony-free_ceremony_outdoor[checked]'));
    }

    public function test_party_matches_yes_and_limited_and_kids_a_playground_too(): void
    {
        $this->venue(['name' => 'Gut Ja'], static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::Yes, null, null, null));
        $this->venue(['name' => 'Gut Begrenzt'], static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::Limited, null, null, null));
        $this->venue(['name' => 'Gut Nein'], static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::No, null, null, null));
        $this->terms($this->venue(['name' => 'Hof Spielplatz']), [[TermGroup::Surroundings, 'playground']]);

        $party = $this->names($this->get('/locations?party=1'));
        sort($party);
        self::assertSame(['Gut Begrenzt', 'Gut Ja'], $party);
        self::assertSame(['Hof Spielplatz'], $this->names($this->get('/locations?kids=1')));
        self::assertCount(0, $this->get('/locations')->filter('#filter-more-surroundings-playground'), 'The playground is no surroundings chip.');
    }

    public function test_the_button_counts_params_and_clear_drops_all_of_them(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?canton=zh&price[]=moderate&curfew=none');
        self::assertSame(['Zürich', 'Filter (2)'], $this->chips($crawler));

        $crawler = $this->get('/locations?canton=zh&price[]=moderate&curfew=none&ceremony[]=chapel&amenity[]=overnight&usage[]=exclusive&dining[]=vegan&party=1&kids=1&menu=100');
        self::assertSame(['Zürich', 'Filter (9)'], $this->chips($crawler));
        self::assertSame('/locations', $crawler->filter('#filter-more a[data-overlay-clear]')->attr('href'));
    }

    public function test_the_live_count_equals_the_rendered_total(): void
    {
        $this->weddingVenue('Schloss Seeblick');
        $this->weddingVenue('Gut Seeblick');
        $this->venue(['name' => 'Remise Anderswo']);
        $query = 'price[]=moderate&curfew=none&amenity[]=overnight&usage[]=exclusive&ceremony[]=chapel&party=1&kids=1&menu=100';

        $total = $this->get('/locations?'.$query)->filter('.card')->count();
        $this->client->request('GET', '/_search/count?'.$query);

        self::assertSame(2, $total);
        self::assertSame(['count' => 2], json_decode((string) $this->client->getResponse()->getContent(), true));
    }

    /**
     * The card is a photo with name, place and kind; price, ambience and summary are on the detail page.
     */
    public function test_a_card_shows_neither_price_nor_ambience(): void
    {
        $this->venue(
            ['name' => 'Schloss Beides'],
            static function (Venue $venue): void {
                $venue->changePackage(Package::Standard, null);
                $venue->changePriceLevel(PriceLevel::Medium);
            },
            static fn (VenueTranslation $translation) => $translation->describeWedding('Romantisch ländlich', null),
        );

        $card = $this->get('/locations')->filter('.card');

        self::assertCount(1, $card);
        self::assertStringNotContainsString('Mittel', $card->text());
        self::assertStringNotContainsString('Romantisch ländlich', $card->text());
        self::assertCount(0, $card->filter('.card__summary'));
    }

    private function get(string $uri): Crawler
    {
        $crawler = $this->client->request('GET', $uri);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * The active filters: a chip each for place, region and guests, then the dialog button's "Filter (N)".
     *
     * @return list<string>
     */
    private function chips(Crawler $crawler): array
    {
        $chips = $crawler->filter('.filter-bar .chip')->each(static fn (Crawler $chip): string => $chip->text());
        $button = $crawler->filter('.filter-bar [popovertarget="filter-more"]:not([popovertargetaction])')->text();

        return 'Filter' === $button ? $chips : [...$chips, $button];
    }

    /**
     * @return list<string>
     */
    private function names(Crawler $crawler): array
    {
        return $crawler->filter('.card__link')->each(static fn (Crawler $link): string => $link->text());
    }

    /**
     * @return list<string>
     */
    private function legends(Crawler $crawler): array
    {
        return $crawler->filter('legend')->each(static fn (Crawler $legend): string => $legend->text());
    }

    /**
     * @return list<string>
     */
    private function values(Crawler $crawler, string $name): array
    {
        return $crawler->filter(\sprintf('#filter-more input[name="%s"]', $name))->each(
            static fn (Crawler $input): string => (string) $input->attr('value'),
        );
    }

    /**
     * A published venue with a German translation.
     *
     * @param array<string, mixed>                    $attributes
     * @param (callable(Venue): void)|null            $change     applied before the venue is stored
     * @param (callable(VenueTranslation): void)|null $describe   applied to the German translation
     */
    private function venue(array $attributes = [], ?callable $change = null, ?callable $describe = null): Venue
    {
        $factory = VenueFactory::new();
        $venue = (null === $change ? $factory : $factory->afterInstantiate($change(...)))->create($attributes);
        $translation = VenueTranslationFactory::new();
        (null === $describe ? $translation : $translation->afterInstantiate($describe(...)))->create(['venue' => $venue]);

        return $venue;
    }

    /**
     * A venue that matches one value of every new parameter.
     */
    private function weddingVenue(string $name): Venue
    {
        $venue = $this->venue(['name' => $name], static function (Venue $venue): void {
            $venue->changePackage(Package::Standard, null); // a Gratis venue shows no prices (D-035)
            $venue->changePrices(null, null, 90_00, null, null, null); // CHF 90 per guest: günstig (PriceLevel::forMenuPrice)
            $venue->describePartyRules(PartyAllowed::Yes, false, null, null);
            $venue->describeCatering(Catering::InHouseOrOwn, null); // amenity[]=external_caterers (#83)
        });
        $this->terms($venue, [[TermGroup::Ceremony, 'chapel'], [TermGroup::Amenity, 'overnight'], [TermGroup::Usage, 'exclusive'], [TermGroup::Amenity, 'kids_room']]);

        return $venue;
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
