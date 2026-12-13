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
        self::assertSame(['weitere Filter (1)'], $this->chips($crawler));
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
        $this->venue([], static fn (Venue $venue) => $venue->changePriceLevel(PriceLevel::Moderate)); // Gratis: shows no prices (D-035)

        $crawler = $this->get('/locations');

        self::assertSame(['moderate'], $this->values($crawler, 'price[]'));
        self::assertSame(['chapel'], $this->values($crawler, 'ceremony[]'));
        self::assertSame(['overnight'], $this->values($crawler, 'amenity[]'));
        self::assertSame([], $this->values($crawler, 'usage[]'));
        self::assertSame([], $this->values($crawler, 'curfew'));
        self::assertSame([], $this->values($crawler, 'party'));
        self::assertSame([], $this->values($crawler, 'kids'));
        self::assertCount(0, $crawler->filter('#filter-more-menu'));
        self::assertSame(['Preisniveau', 'Trauung', 'Feier und Ausstattung'], $this->legends($crawler->filter('#filter-more')));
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
        self::assertSame(['Feier und Ausstattung'], $this->legends($crawler->filter('#filter-more')));
    }

    public function test_without_facts_the_group_is_absent_and_only_the_name_shows(): void
    {
        // Facts without a column-E control: a level other than günstig, no party, codes that do not filter.
        $venue = $this->venue([], static function (Venue $venue): void {
            $venue->changePriceLevel(PriceLevel::Medium);
            $venue->describePartyRules(PartyAllowed::No, null, null, null);
        });
        $this->terms($venue, [[TermGroup::Amenity, 'tent'], [TermGroup::Usage, 'multiple_weddings'], [TermGroup::Dining, 'gluten_free']]);

        $crawler = $this->get('/locations');

        self::assertCount(0, $crawler->filter('#filter-more fieldset'));
        self::assertCount(1, $crawler->filter('.filter-more__group'), 'No empty group renders.');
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
        self::assertCount(0, $crawler->filter('#filter-more input[type="hidden"]'));
        self::assertSame(['weitere Filter (7)'], $this->chips($crawler));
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
        self::assertSame(['weitere Filter (1)'], $this->chips($crawler));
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

    public function test_the_group_comes_first_after_the_name(): void
    {
        $venue = $this->weddingVenue('Schloss Seeblick');
        $this->terms($venue, [[TermGroup::Setting, 'lake'], [TermGroup::Dining, 'vegan']]);

        $crawler = $this->get('/locations');

        $groups = $crawler->filter('.filter-more__group');
        self::assertCount(4, $groups);
        self::assertCount(1, $groups->eq(0)->filter('#filter-more-q'));
        self::assertSame(['Preisniveau', 'Trauung', 'Feier und Ausstattung'], $this->legends($groups->eq(1)));
        self::assertSame(['Lage'], $this->legends($groups->eq(2)));
        self::assertSame(['Ernährung'], $this->legends($groups->eq(3)));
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
        self::assertSame(['weitere Filter (1)'], $this->chips($crawler));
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

    public function test_the_pill_counts_params_and_its_links_drop_all_of_them(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?canton=zh&price[]=moderate&curfew=none');
        self::assertSame(['Zürich', 'weitere Filter (2)'], $this->chips($crawler));

        $crawler = $this->get('/locations?canton=zh&price[]=moderate&curfew=none&ceremony[]=chapel&amenity[]=overnight&usage[]=exclusive&dining[]=vegan&party=1&kids=1&menu=100');
        self::assertSame(['Zürich', 'weitere Filter (9)'], $this->chips($crawler));
        self::assertSame('/locations?canton=zh', $crawler->filter('.chip--more a')->attr('href'));
        self::assertSame('/locations?canton=zh', $crawler->filter('#filter-more a[data-overlay-clear]')->attr('href'));
    }

    public function test_the_region_form_carries_them_as_hidden_state(): void
    {
        $this->venue();

        $crawler = $this->get('/locations?menu=100&kids=1&party=1&price[]=moderate&curfew=none&ceremony[]=chapel&amenity[]=overnight&usage[]=exclusive&dining[]=vegan');

        self::assertSame(
            ['ceremony[]=chapel', 'amenity[]=overnight', 'usage[]=exclusive', 'dining[]=vegan', 'price[]=moderate', 'curfew=none', 'party=1', 'kids=1', 'menu=100'],
            $crawler->filter('#filter-region-form input[type="hidden"]:not([data-region-value])')->each(
                static fn (Crawler $input): string => $input->attr('name').'='.$input->attr('value'),
            ),
        );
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

    public function test_a_card_shows_its_price_and_ambience_as_tags(): void
    {
        $ambience = str_repeat('Romantisch ', 5).'ländl';
        self::assertSame(60, mb_strlen($ambience));
        // The Preisniveau shows only where the package shows prices (D-035), so both priced venues are Standard.
        $this->venue(
            ['name' => 'Schloss Beides'],
            static function (Venue $venue): void {
                $venue->changePackage(Package::Standard, null);
                $venue->changePriceLevel(PriceLevel::Medium);
            },
            static fn (VenueTranslation $translation) => $translation->describeWedding($ambience, null),
        );
        $this->venue(['name' => 'Gut Preis'], static function (Venue $venue): void {
            $venue->changePackage(Package::Standard, null);
            $venue->changePriceLevel(PriceLevel::Exclusive);
        });
        $this->venue(['name' => 'Remise Stimmung'], null, static fn (VenueTranslation $translation) => $translation->describeWedding('Rustikal', null));
        $this->venue(['name' => 'Scheune Ohne']);

        $cards = [];
        foreach ($this->get('/locations')->filter('.card') as $node) {
            $card = new Crawler($node);
            $cards[$card->filter('.card__link')->text()] = $card;
        }

        self::assertSame(['Mittel', $ambience], $this->tags($cards['Schloss Beides']));
        self::assertSame('Preisniveau:', $cards['Schloss Beides']->filter('.card__tags li')->first()->filter('.visually-hidden')->text());
        self::assertSame(['Exklusiv'], $this->tags($cards['Gut Preis']));
        self::assertSame(['Rustikal'], $this->tags($cards['Remise Stimmung']));
        self::assertCount(0, $cards['Remise Stimmung']->filter('.card__tags .visually-hidden'), 'Only the price gets the prefix.');
        self::assertCount(0, $cards['Scheune Ohne']->filter('.card__tags'));
        self::assertCount(1, $cards['Schloss Beides']->filter('.card__summary + .card__tags'));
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
     * @return list<string>
     */
    private function tags(Crawler $card): array
    {
        return $card->filter('.card__tags .tag')->each(static fn (Crawler $tag): string => $tag->text());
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
