<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Factory\RoomFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenuePhotoTranslationFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Town;
use App\Geo\ValueObject\Canton;
use App\Search\ReadModel\KnownTerms;
use App\Search\ReadModel\KnownTermsQuery;
use App\Search\ReadModel\ListingCard;
use App\Search\ReadModel\ListingQuery;
use App\Search\ReadModel\ListingSql;
use App\Search\ReadModel\SearchCriteria;
use App\Shared\Translation\EnabledLocale;
use App\Shared\Translation\TranslationJoin;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Search\ExpertReports;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueTranslation;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenuePlace;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * Every listing filter, the S6 order, paging, photos and the query count against app_test.
 * Each test runs in a rolled-back transaction.
 */
final class ListingQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const NOW = '2026-10-30 10:00:00';

    private EntityManagerInterface $em;
    private Connection $connection;
    private KnownTerms $known;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $this->known = (new KnownTermsQuery($this->connection))->all();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_venue_without_a_town_is_a_card_and_is_counted(): void
    {
        $this->venue('Seehaus Stäfa', ['town' => $this->town('Stäfa')]);
        DetailVenues::withoutPlace();
        DetailVenues::inCantonOnly();

        $page = $this->query()->results(SearchCriteria::none(), 'de');

        self::assertSame(3, $page->total);
        self::assertCount(3, $page->cards);
        self::assertArrayHasKey('Wiesenhof Ohne Ort', $this->byName($page->cards));
    }

    public function test_a_card_carries_the_place_it_knows(): void
    {
        $this->venue('Seehaus Stäfa', ['town' => $this->town('Stäfa')]);
        DetailVenues::withoutPlace();
        DetailVenues::inCantonOnly();
        DetailVenues::inRegionOnly($this->em, 'Schweizweit');

        $cards = $this->byName($this->query()->results(SearchCriteria::none(), 'de')->cards);

        self::assertEquals(new VenuePlace('Stäfa', Canton::ZH, null), $cards['Seehaus Stäfa']->place);
        self::assertEquals(new VenuePlace(null, Canton::ZH, null), $cards['Scheune Nur Kanton']->place);
        self::assertEquals(new VenuePlace(null, null, 'Schweizweit'), $cards['Remise Nur Region']->place);
        self::assertEquals(new VenuePlace(null, null, null), $cards['Wiesenhof Ohne Ort']->place);
    }

    public function test_canton(): void
    {
        $this->venue('Seehaus Zürich', ['town' => $this->town('Zürich')]);
        $this->venue('Seehaus Stäfa', ['town' => $this->town('Stäfa')]);
        $this->venue('Landgut Bern', ['town' => $this->town('Bern')]);

        $this->assertMatches(['Seehaus Stäfa', 'Seehaus Zürich'], 'canton=zh');
        $this->assertMatches(['Landgut Bern'], 'canton=be');
        $this->assertMatches([], 'canton=ge');
    }

    public function test_town_with_radius_zero(): void
    {
        $zurich = $this->town('Zürich');
        $this->venue('Seehaus Zürich', ['town' => $zurich]);
        $this->venue('Seehaus Stäfa', ['town' => $this->town('Stäfa')]);

        $this->assertMatches(['Seehaus Zürich'], 'place='.$zurich->id().'&radius=0');
    }

    public function test_zip_with_radius_zero(): void
    {
        $this->venue('Seehaus Zürich', ['town' => $this->town('Zürich')]);
        $this->venue('Seehaus Stäfa', ['town' => $this->town('Stäfa'), 'zip' => '8712']);

        $this->assertMatches(['Seehaus Stäfa'], 'place=8712&radius=0');
    }

    public function test_radius_around_a_town_measures_the_venue_coordinates(): void
    {
        $zurich = $this->town('Zürich');
        $this->venue('Mitte', ['town' => $zurich, 'lat' => $zurich->lat(), 'lng' => $zurich->lng()]);
        $this->venue('Drei Kilometer', ['town' => $zurich, 'lat' => $zurich->lat() + 0.027, 'lng' => $zurich->lng()]);
        $this->venue('Zwanzig Kilometer', ['town' => $zurich, 'lat' => $zurich->lat() + 0.18, 'lng' => $zurich->lng()]);

        $this->assertMatches(['Drei Kilometer', 'Mitte'], 'place='.$zurich->id());
        $this->assertMatches(['Drei Kilometer', 'Mitte'], 'place='.$zurich->id().'&radius=5');
        $this->assertMatches(['Drei Kilometer', 'Mitte', 'Zwanzig Kilometer'], 'place='.$zurich->id().'&radius=25');
        $this->assertMatches(['Drei Kilometer', 'Mitte'], 'place=8001&radius=5');
    }

    #[DataProvider('unknownPlaces')]
    public function test_an_unknown_place_matches_nothing(string $query): void
    {
        $this->venue('Seehaus Zürich', ['town' => $this->town('Zürich')]);

        $this->assertMatches([], $query);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownPlaces(): iterable
    {
        $uuid = Uuid::v7()->toRfc4122();
        yield 'unknown town, radius 0' => ['place='.$uuid.'&radius=0'];
        yield 'unknown town, radius 5' => ['place='.$uuid];
        yield 'unknown ZIP, radius 0' => ['place=0000&radius=0'];
        yield 'unknown ZIP, radius 5' => ['place=0000'];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('guestBands')]
    public function test_a_guest_band_matches_capacity_max_inside_its_bounds(string $guests, array $expected): void
    {
        foreach ([50, 51, 100, 101, 150, 151, 500] as $max) {
            $this->venue(\sprintf('Max %03d', $max), ['capacityMax' => $max, 'capacityMin' => null]);
        }
        $this->venue('Max 100 Min 90', ['capacityMax' => 100, 'capacityMin' => 90]);

        $this->assertMatches($expected, 'guests='.$guests);
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function guestBands(): iterable
    {
        yield 'bis 50' => ['50', ['Max 050']];
        yield 'bis 100' => ['100', ['Max 051', 'Max 100', 'Max 100 Min 90']];
        yield 'bis 150' => ['150', ['Max 101', 'Max 150']];
        yield 'über 150' => ['151', ['Max 151', 'Max 500']];
    }

    public function test_capacity_min_is_ignored_by_the_band(): void
    {
        $this->venue('Gross', ['capacityMax' => 300, 'capacityMin' => 250]);

        $this->assertMatches(['Gross'], 'guests=151');
        $this->assertMatches(['Gross'], 'guests=200');
    }

    public function test_a_region_matches_the_venues_with_a_row_of_exactly_that_region(): void
    {
        // Kriens' two rows by rule (module-geo): luzern and its parent vierwaldstaettersee.
        $this->inRegions($this->venue('Kriens'), ['luzern', 'vierwaldstaettersee']);
        $this->inRegions($this->venue('Zürich'), ['zuerich']);
        $this->venue('Ohne Region');

        $this->assertMatches(['Kriens'], 'region=luzern');
        $this->assertMatches(['Kriens'], 'region=vierwaldstaettersee');
        $this->assertMatches(['Zürich'], 'region=zuerich');
        $this->assertMatches([], 'region=gibt-es-nicht');
        $this->assertMatches(['Kriens', 'Ohne Region', 'Zürich'], 'region=Luzern');
    }

    public function test_several_regions_match_the_venues_in_any_of_them_once(): void
    {
        $this->inRegions($this->venue('Kriens'), ['luzern', 'vierwaldstaettersee']);
        $this->inRegions($this->venue('Zürich'), ['zuerich']);
        $this->inRegions($this->venue('Bern', ['capacityMax' => 40]), ['bern']);
        $this->venue('Ohne Region');

        $this->assertMatches(['Kriens', 'Zürich'], 'region[]=luzern&region[]=zuerich');
        $this->assertMatches(['Kriens'], 'region[]=luzern&region[]=vierwaldstaettersee');
        $this->assertMatches(['Zürich'], 'region[]=zuerich&region[]=gibt-es-nicht');
        // OR among the regions, AND with every other filter.
        $this->assertMatches(['Bern'], 'region[]=bern&region[]=zuerich&guests=50');
    }

    public function test_a_region_does_not_walk_over_its_children(): void
    {
        self::assertSame('aargau', $this->connection->fetchOne("SELECT p.slug FROM regions r JOIN regions p ON p.id = r.parent_id WHERE r.slug = 'aarau'"));
        $this->inRegions($this->venue('Nur Aarau'), ['aarau']);

        $this->assertMatches(['Nur Aarau'], 'region=aarau');
        $this->assertMatches([], 'region=aargau');
    }

    public function test_capacity_min_matches_capacity_max_from_that_number_up(): void
    {
        foreach ([79, 80, 140] as $max) {
            $this->venue(\sprintf('Max %03d', $max), ['capacityMax' => $max, 'capacityMin' => null]);
        }

        $this->assertMatches(['Max 080', 'Max 140'], 'capacity_min=80');
        $this->assertMatches(['Max 079', 'Max 080', 'Max 140'], 'capacity_min=79');
        $this->assertMatches(['Max 080'], 'capacity_min=80&guests=100');
    }

    public function test_kind_capacity_min_and_region_combine_with_and(): void
    {
        $hall = static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Hall);
        $this->inRegions($this->venue('Saal Zürich', ['capacityMax' => 120], change: $hall), ['zuerich']);
        $this->inRegions($this->venue('Kleiner Saal Zürich', ['capacityMax' => 79], change: $hall), ['zuerich']);
        $this->inRegions($this->venue('Saal Luzern', ['capacityMax' => 120], change: $hall), ['luzern', 'vierwaldstaettersee']);
        $this->inRegions($this->venue('Schloss Zürich', ['capacityMax' => 120], change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle)), ['zuerich']);
        $this->venue('Saal ohne Region', ['capacityMax' => 120], change: $hall);

        $this->assertMatches(['Saal Zürich'], 'kind[]=hall&capacity_min=80&region=zuerich');
        $this->assertMatches(['Kleiner Saal Zürich', 'Saal Zürich'], 'kind[]=hall&region=zuerich');
        $this->assertMatches(['Saal Luzern', 'Saal Zürich', 'Saal ohne Region'], 'kind[]=hall&capacity_min=80');
    }

    #[DataProvider('nameQueries')]
    public function test_name_search_folds_umlauts_and_case(string $q): void
    {
        $this->venue('Gasthof Müller');
        $this->venue('Seehaus Huber');

        $this->assertMatches(['Gasthof Müller'], 'q='.rawurlencode($q));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function nameQueries(): iterable
    {
        yield 'German transliteration' => ['mueller'];
        yield 'accent-free' => ['muller'];
        yield 'upper case umlaut' => ['MÜLLER'];
        yield 'two words' => ['gasthof mül'];
    }

    public function test_a_name_query_that_folds_to_nothing_matches_nothing(): void
    {
        $this->venue('Gasthof Müller');

        $this->assertMatches([], 'q='.rawurlencode('日本'));
    }

    public function test_setting_values_combine_with_or(): void
    {
        $this->venue('See', terms: [[TermGroup::Setting, 'lake']]);
        $this->venue('Land', terms: [[TermGroup::Setting, 'countryside']]);
        $this->venue('Stadt', terms: [[TermGroup::Setting, 'city']]);

        $this->assertMatches(['Land', 'See'], 'setting[]=lake&setting[]=countryside');
    }

    public function test_a_kind_finds_a_venue_by_its_main_kind_and_by_a_further_kind(): void
    {
        $this->venue('Schloss', change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle));
        $this->venue('Schlosshotel', terms: [[TermGroup::Kind, 'castle'], [TermGroup::Kind, 'restaurant']], change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Hotel));
        $this->venue('Scheune', change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::FarmBarn));
        $this->venue('Ohne Art');

        $this->assertMatches(['Schloss', 'Schlosshotel'], 'kind[]=castle');
        $this->assertMatches(['Schlosshotel'], 'kind[]=hotel');
        $this->assertMatches(['Schlosshotel'], 'kind[]=restaurant');
        $this->assertMatches([], 'kind[]=winery');
    }

    public function test_kind_values_combine_with_or(): void
    {
        $this->venue('Schloss', change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle));
        $this->venue('Scheune', terms: [[TermGroup::Kind, 'farm_barn']], change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Restaurant));
        $this->venue('Hotel', change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Hotel));

        $this->assertMatches(['Scheune', 'Schloss'], 'kind[]=castle&kind[]=farm_barn');
    }

    public function test_two_styles_widen_the_result(): void
    {
        $this->venue('Rustikal', terms: [[TermGroup::Style, 'rustic']]);
        $this->venue('Modern', terms: [[TermGroup::Style, 'modern'], [TermGroup::Style, 'elegant']]);
        $this->venue('Boho', terms: [[TermGroup::Style, 'boho']]);
        $this->venue('Ohne Stil');

        $this->assertMatches(['Rustikal'], 'style[]=rustic');
        $this->assertMatches(['Modern', 'Rustikal'], 'style[]=rustic&style[]=modern');
    }

    public function test_kind_and_style_combine_with_and(): void
    {
        $this->venue('Rustikales Schloss', terms: [[TermGroup::Style, 'rustic']], change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle));
        $this->venue('Modernes Schloss', terms: [[TermGroup::Style, 'modern']], change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle));
        $this->venue('Rustikale Scheune', terms: [[TermGroup::Style, 'rustic']], change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::FarmBarn));

        $this->assertMatches(['Rustikales Schloss'], 'kind[]=castle&style[]=rustic');
    }

    public function test_building_in_the_query_string_is_ignored(): void
    {
        $this->venue('Schloss', change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle));
        $this->venue('Hotel', change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Hotel));

        $this->assertMatches(['Hotel', 'Schloss'], 'building[]=castle');
        $this->assertMatches(['Hotel', 'Schloss'], 'building=castle');
        self::assertSame([], $this->criteria('building[]=castle')->toQuery());
    }

    public function test_a_kind_selection_filters_by_main_and_further_kind(): void
    {
        $this->venue('Schloss', change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle));
        $this->venue('Scheune', terms: [[TermGroup::Kind, 'castle']], change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::FarmBarn));
        $this->venue('Hotel', change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Hotel));
        // As LandingPageController does with the seeded page `schloss` (#66): its stored selection.
        /** @var InputBag<string> $bag */
        $bag = new InputBag(['kind' => ['castle']]);

        $criteria = SearchCriteria::fromQuery($bag, $this->known);

        $names = array_map(static fn (ListingCard $card): string => $card->name, $this->query()->results($criteria, 'de')->cards);
        sort($names);

        self::assertSame(['Scheune', 'Schloss'], $names);
        self::assertSame(2, $this->query()->count($criteria));
    }

    #[DataProvider('andGroups')]
    public function test_property_values_combine_with_and(string $param, TermGroup $group, string $first, string $second): void
    {
        $this->venue('Beides', terms: [[$group, $first], [$group, $second]]);
        $this->venue('Nur eines', terms: [[$group, $first]]);
        $this->venue('Keines');

        $this->assertMatches(['Beides'], \sprintf('%1$s[]=%2$s&%1$s[]=%3$s', $param, $first, $second));
        $this->assertMatches(['Beides', 'Nur eines'], \sprintf('%s[]=%s', $param, $first));
    }

    /**
     * @return iterable<string, array{string, TermGroup, string, string}>
     */
    public static function andGroups(): iterable
    {
        yield 'ceremony' => ['ceremony', TermGroup::Ceremony, 'chapel', 'free_ceremony'];
        yield 'amenity' => ['amenity', TermGroup::Amenity, 'overnight', 'lake_view'];
        yield 'dining' => ['dining', TermGroup::Dining, 'vegan', 'halal'];
    }

    public function test_surroundings_filters_on_the_garden_alone(): void
    {
        $this->venue('Garten', terms: [[TermGroup::Surroundings, 'garden']]);
        $this->venue('Terrasse', terms: [[TermGroup::Surroundings, 'terrace']]);

        $this->assertMatches(['Garten'], 'surroundings[]=garden');
        $this->assertMatches(['Garten', 'Terrasse'], 'surroundings[]=terrace');
    }

    public function test_free_ceremony_means_indoors_or_outdoors_and_outdoor_means_outdoors_only(): void
    {
        $this->venue('Drinnen', terms: [[TermGroup::Ceremony, 'free_ceremony']]);
        $this->venue('Draussen', terms: [[TermGroup::Ceremony, 'free_ceremony_outdoor']]);
        $this->venue('Draussen mit Kapelle', terms: [[TermGroup::Ceremony, 'free_ceremony_outdoor'], [TermGroup::Ceremony, 'chapel']]);
        $this->venue('Kapelle', terms: [[TermGroup::Ceremony, 'chapel']]);

        $this->assertMatches(['Draussen', 'Draussen mit Kapelle', 'Drinnen'], 'ceremony[]=free_ceremony');
        $this->assertMatches(['Draussen', 'Draussen mit Kapelle'], 'ceremony[]=free_ceremony_outdoor');
        // The other ceremony codes still combine with AND.
        $this->assertMatches(['Draussen mit Kapelle'], 'ceremony[]=free_ceremony&ceremony[]=chapel');
        $this->assertMatches(['Draussen', 'Draussen mit Kapelle'], 'ceremony[]=free_ceremony&ceremony[]=free_ceremony_outdoor');
    }

    public function test_dogs_allowed_filters_on_its_one_code(): void
    {
        $this->venue('Hund', terms: [[TermGroup::Amenity, 'dogs_allowed']]);
        $this->venue('Kein Hund', terms: [[TermGroup::Amenity, 'overnight']]);

        $this->assertMatches(['Hund'], 'amenity[]=dogs_allowed');
    }

    public function test_external_caterers_is_the_catering_that_allows_an_own_caterer(): void
    {
        foreach (Catering::cases() as $catering) {
            $this->venue($catering->value, change: static fn (Venue $venue) => $venue->describeCatering($catering, null));
        }
        $this->venue('unbekannt');

        // #83: the alias matches venues.catering, not a term (S110).
        $this->assertMatches(['in_house_or_own', 'own_only'], 'amenity[]=external_caterers');
        $ownCaterer = array_map(
            static fn (Catering $catering): string => $catering->value,
            array_values(array_filter(Catering::cases(), static fn (Catering $catering): bool => $catering->allowsOwnCaterer())),
        );
        self::assertSame(\sprintf("v.catering IN ('%s')", implode("', '", $ownCaterer)), ListingSql::OWN_CATERER);
    }

    public function test_external_caterers_combines_with_the_other_amenities_by_and(): void
    {
        $this->venue('Eigener mit Hund', terms: [[TermGroup::Amenity, 'dogs_allowed']], change: static fn (Venue $venue) => $venue->describeCatering(Catering::OwnOnly, null));
        $this->venue('Eigener', change: static fn (Venue $venue) => $venue->describeCatering(Catering::InHouseOrOwn, null));
        $this->venue('Hund', terms: [[TermGroup::Amenity, 'dogs_allowed']], change: static fn (Venue $venue) => $venue->describeCatering(Catering::InHouse, null));

        $this->assertMatches(['Eigener mit Hund'], 'amenity[]=external_caterers&amenity[]=dogs_allowed');
        $this->assertMatches(['Eigener', 'Eigener mit Hund'], 'amenity[]=external_caterers');
    }

    public function test_party_means_allowed_with_or_without_limits(): void
    {
        $this->venue('Ja', change: static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::Yes, null, null, null));
        $this->venue('Eingeschränkt', change: static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::Limited, null, null, null));
        $this->venue('Nein', change: static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::No, null, null, null));
        $this->venue('Unbekannt');

        $this->assertMatches(['Eingeschränkt', 'Ja'], 'party=1');
    }

    public function test_kids_means_a_kids_room_or_a_playground(): void
    {
        $this->venue('Kinderraum', terms: [[TermGroup::Amenity, 'kids_room']]);
        $this->venue('Spielplatz', terms: [[TermGroup::Surroundings, 'playground']]);
        $this->venue('Beides', terms: [[TermGroup::Amenity, 'kids_room'], [TermGroup::Surroundings, 'playground']]);
        $this->venue('Garten', terms: [[TermGroup::Surroundings, 'garden']]);
        $this->venue('Garten mit Spielplatz', terms: [[TermGroup::Surroundings, 'garden'], [TermGroup::Surroundings, 'playground']]);

        $this->assertMatches(['Beides', 'Garten mit Spielplatz', 'Kinderraum', 'Spielplatz'], 'kids=1');
        // playground is no longer a surroundings filter code, so it is dropped; kids still combines with garden (AND).
        $this->assertMatches(['Garten mit Spielplatz'], 'kids=1&surroundings[]=garden&surroundings[]=playground');
    }

    public function test_menu_is_the_most_a_cheapest_menu_may_cost_per_guest(): void
    {
        $menu = static fn (int $rappen, Package $package = Package::Standard): \Closure => static function (Venue $venue) use ($rappen, $package): void {
            $venue->changePrices(null, null, $rappen, null, null, null);
            $venue->changePackage($package, null);
        };
        $this->venue('Günstig', change: $menu(9_500));
        $this->venue('Am Limit', change: $menu(12_000));
        $this->venue('Teurer', change: $menu(12_001));
        $this->venue('Unbekannt', change: static fn (Venue $venue) => $venue->changePackage(Package::Standard, null));
        // D-035: a Gratis venue's menu price is not shown, so it is no filter value either.
        $this->venue('Gratis', change: $menu(9_500, Package::Free));

        $this->assertMatches(['Am Limit', 'Günstig'], 'menu=120');
        $this->assertMatches(['Günstig'], 'menu=100');
        $this->assertMatches([], 'menu=94');
    }

    public function test_usage_filters_on_its_one_code(): void
    {
        $this->venue('Exklusiv', terms: [[TermGroup::Usage, 'exclusive']]);
        $this->venue('Mehrere', terms: [[TermGroup::Usage, 'multiple_weddings']]);

        $this->assertMatches(['Exklusiv'], 'usage[]=exclusive');
    }

    public function test_a_price_level_matches_only_venues_that_show_prices(): void
    {
        foreach ([Package::Free, Package::Standard, Package::Premium] as $package) {
            $this->venue('Moderat '.$package->value, change: static function (Venue $venue) use ($package): void {
                $venue->changePriceLevel(PriceLevel::Moderate);
                $venue->changePackage($package, null);
            });
        }
        foreach (['Mittel' => PriceLevel::Medium, 'Exklusiv' => PriceLevel::Exclusive] as $name => $level) {
            $this->venue($name, change: static function (Venue $venue) use ($level): void {
                $venue->changePriceLevel($level);
                $venue->changePackage(Package::Standard, null);
            });
        }
        $this->venue('Mittel gratis', change: static fn (Venue $venue) => $venue->changePriceLevel(PriceLevel::Medium));
        $this->venue('Unbekannt', change: static fn (Venue $venue) => $venue->changePackage(Package::Standard, null));

        // D-035: a Gratis venue's price level is not shown, so it is no filter value either.
        $this->assertMatches(['Moderat premium', 'Moderat standard'], 'price[]=moderate');
        $this->assertMatches(['Mittel'], 'price[]=medium');
        $this->assertMatches(['Exklusiv'], 'price[]=exclusive');
        // OR among the levels: a venue has one.
        $this->assertMatches(['Exklusiv', 'Mittel'], 'price[]=medium&price[]=exclusive');
        $this->assertMatches(['Exklusiv', 'Mittel', 'Moderat premium', 'Moderat standard'], 'price[]=moderate&price[]=medium&price[]=exclusive');
    }

    public function test_no_curfew_means_the_venue_said_so(): void
    {
        $this->venue('Ohne', change: static fn (Venue $venue) => $venue->describePartyRules(null, false, null, null));
        $this->venue('Mit', change: static fn (Venue $venue) => $venue->describePartyRules(null, true, null, null));
        $this->venue('Unbekannt');

        $this->assertMatches(['Ohne'], 'curfew=none');
    }

    public function test_the_wedding_filters_combine_with_and(): void
    {
        $all = static function (?PartyAllowed $party = PartyAllowed::Yes, bool $curfew = false, ?int $menu = 9_000): \Closure {
            return static function (Venue $venue) use ($party, $curfew, $menu): void {
                $venue->changePrices(null, null, $menu, null, PriceLevel::Moderate, null);
                $venue->changePackage(Package::Standard, null);
                $venue->describePartyRules($party, $curfew, null, null);
            };
        };
        $terms = [[TermGroup::Ceremony, 'chapel'], [TermGroup::Amenity, 'overnight'], [TermGroup::Dining, 'vegan'], [TermGroup::Amenity, 'kids_room']];
        $this->venue('Alles', terms: $terms, change: $all());
        $this->venue('Ohne Preis', terms: $terms, change: $all(menu: null));
        $this->venue('Mit Sperrstunde', terms: $terms, change: $all(curfew: true));
        $this->venue('Keine Party', terms: $terms, change: $all(party: PartyAllowed::No));
        $this->venue('Ohne Kapelle', terms: \array_slice($terms, 1), change: $all());
        $this->venue('Ohne Kinder', terms: \array_slice($terms, 0, 3), change: $all());

        $this->assertMatches(['Alles'], 'price[]=moderate&curfew=none&ceremony[]=chapel&amenity[]=overnight&dining[]=vegan&party=1&kids=1&menu=100');
    }

    #[DataProvider('accessThresholds')]
    public function test_access_thresholds(string $access, int $slot, string $limit, string $beyond): void
    {
        $this->venue('Am Limit', distances: $this->distances($slot, $limit));
        $this->venue('Darüber', distances: $this->distances($slot, $beyond));
        $this->venue('Unbekannt');

        $this->assertMatches(['Am Limit'], 'access[]='.$access);
    }

    /**
     * @return iterable<string, array{string, int, string, string}>
     */
    public static function accessThresholds(): iterable
    {
        yield 'station' => ['station', 0, '1.0', '1.1'];
    }

    public function test_removed_access_values_and_room_facts_filter_nothing(): void
    {
        $this->venue('Autobahn', distances: [null, '5.0', '5.0'], rooms: [3, 150]);
        $this->venue('Ohne Angaben');

        $this->assertMatches(['Autobahn', 'Ohne Angaben'], 'access[]=highway&access[]=airport&rooms=2&area=100&height=2.5');
    }

    public function test_groups_combine_with_and(): void
    {
        $zurich = $this->town('Zürich');
        $this->venue('See Zürich', ['town' => $zurich], [[TermGroup::Setting, 'lake']]);
        $this->venue('See Bern', ['town' => $this->town('Bern')], [[TermGroup::Setting, 'lake']]);
        $this->venue('Stadt Zürich', ['town' => $zurich], [[TermGroup::Setting, 'city']]);

        $this->assertMatches(['See Zürich'], 'canton=zh&setting[]=lake');
    }

    public function test_only_published_venues_with_a_default_translation_are_listed(): void
    {
        $this->venue('Publiziert');
        $this->venue('Entwurf', ['status' => VenueStatus::Unpublished]);
        $untranslated = VenueFactory::createOne(['name' => 'Ohne Deutsch']);
        VenueTranslationFactory::createOne(['venue' => $untranslated, 'locale' => 'fr']);
        VenueFactory::createOne(['name' => 'Ohne Übersetzung']);

        $this->assertMatches(['Publiziert'], '');
    }

    public function test_package_comes_first(): void
    {
        $packages = Package::cases();
        for ($i = 0; $i < 10; ++$i) {
            // Every Gratis venue carries an award, no paid one does: an award must not lift a venue (S6).
            $package = $packages[$i % \count($packages)];
            $award = Package::Free === $package ? Award::BeliebteLocation : null;
            $this->venue('Venue '.$i, change: static fn (Venue $venue) => $venue->changePackage($package, $award));
        }

        $cards = $this->query()->results(SearchCriteria::none(), 'de')->cards;
        $ranks = array_map(static fn (ListingCard $card): int => $card->package->rank(), $cards);

        self::assertCount(10, $ranks);
        self::assertSame([1, 2, 3], array_values(array_unique($ranks)), 'Premium, then Standard, then Gratis.');
        $sorted = $ranks;
        sort($sorted);
        self::assertSame($sorted, $ranks);
        foreach ($cards as $card) {
            self::assertSame(Package::Free === $card->package, null !== $card->award);
        }
    }

    public function test_the_order_is_stable_within_a_zurich_day_and_changes_with_the_date(): void
    {
        for ($i = 0; $i < 12; ++$i) {
            $this->venue('Venue '.$i);
        }

        $order = fn (string $now): array => array_map(
            static fn (ListingCard $card): string => $card->id,
            $this->query($now)->results(SearchCriteria::none(), 'de')->cards,
        );

        // 23:30 UTC on 30 October is already 31 October in Zurich (CET, UTC+1).
        self::assertSame($order('2026-10-30 23:30:00'), $order('2026-10-31 10:00:00'));
        self::assertNotSame($order('2026-10-30 22:30:00'), $order('2026-10-30 23:30:00'));
        self::assertNotSame($order('2026-10-30 10:00:00'), $order('2026-11-02 10:00:00'));
        self::assertCount(12, $order(self::NOW));
    }

    public function test_paging(): void
    {
        for ($i = 0; $i < 49; ++$i) {
            $this->venue('Venue '.$i);
        }

        $query = $this->query();
        $first = $query->results(SearchCriteria::none(), 'de');
        $second = $query->results(SearchCriteria::none()->withPage(2), 'de');
        $third = $query->results(SearchCriteria::none()->withPage(3), 'de');

        self::assertCount(48, $first->cards);
        self::assertCount(1, $second->cards);
        self::assertSame(49, $first->total);
        self::assertSame(2, $first->lastPage);
        self::assertSame(48, $first->perPage);
        self::assertSame(2, $second->page);
        $ids = static fn (array $cards): array => array_map(static fn (ListingCard $card): string => $card->id, $cards);
        self::assertSame([], array_intersect($ids($first->cards), $ids($second->cards)));
        self::assertSame([], $third->cards);
        self::assertSame(49, $third->total);
        self::assertSame(2, $third->lastPage);
    }

    public function test_an_empty_result_has_one_last_page(): void
    {
        $page = $this->query()->results(SearchCriteria::none(), 'de');

        self::assertSame([], $page->cards);
        self::assertSame(0, $page->total);
        self::assertSame(1, $page->lastPage);
    }

    public function test_a_card_carries_the_price_level_and_ambience(): void
    {
        $venue = VenueFactory::new()
            ->afterInstantiate(static fn (Venue $venue) => $venue->changePriceLevel(PriceLevel::Exclusive))
            ->create(['name' => 'Schloss Mit Fakten']);
        VenueTranslationFactory::new()
            ->afterInstantiate(static fn (VenueTranslation $translation) => $translation->describeWedding('Romantisch', null))
            ->create(['venue' => $venue]);
        $this->venue('Ohne Fakten');

        $cards = $this->byName($this->query()->results(SearchCriteria::none(), 'de')->cards);

        self::assertSame(PriceLevel::Exclusive, $cards['Schloss Mit Fakten']->priceLevel);
        self::assertSame('Romantisch', $cards['Schloss Mit Fakten']->ambience);
        self::assertNull($cards['Ohne Fakten']->priceLevel);
        self::assertNull($cards['Ohne Fakten']->ambience);
    }

    public function test_a_card_carries_the_main_kind_and_the_styles_in_vocabulary_order(): void
    {
        $this->venue(
            'Schloss',
            terms: [[TermGroup::Style, 'vintage'], [TermGroup::Style, 'romantic'], [TermGroup::Style, 'historic'], [TermGroup::Kind, 'hotel'], [TermGroup::Setting, 'lake']],
            change: static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Castle),
        );
        $plain = $this->venue('Ohne Art und Stil');

        $cards = $this->byName($this->query()->results(SearchCriteria::none(), 'de')->cards);

        self::assertSame('castle', $cards['Schloss']->mainKind);
        self::assertSame(['romantic', 'historic', 'vintage'], $cards['Schloss']->styles);
        self::assertNull($cards['Ohne Art und Stil']->mainKind);
        self::assertSame([], $cards['Ohne Art und Stil']->styles);

        $byNumber = $this->query()->cardsByNumbers([$plain->number(), $cards['Schloss']->number], 'de');
        self::assertSame([null, 'castle'], array_map(static fn (ListingCard $card): ?string => $card->mainKind, $byNumber));
        self::assertSame([[], ['romantic', 'historic', 'vintage']], array_map(static fn (ListingCard $card): array => $card->styles, $byNumber));
    }

    public function test_card_fields(): void
    {
        $venue = VenueFactory::new()->package(Package::Premium)->award(Award::Empfehlung)->create([
            'name' => 'Seehaus Stäfa',
            'town' => $this->town('Stäfa'),
            'capacityMin' => 20,
            'capacityMax' => 150,
        ]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'seehaus-staefa', 'summary' => 'Am Zürichsee.']);

        $cards = $this->byName($this->query()->results(SearchCriteria::none(), 'de')->cards);
        $card = $cards['Seehaus Stäfa'];

        self::assertSame($venue->id(), $card->id);
        self::assertSame($venue->number(), $card->number);
        self::assertSame('seehaus-staefa', $card->slug);
        self::assertSame(Package::Premium, $card->package);
        self::assertSame(Award::Empfehlung, $card->award);
        self::assertSame(20, $card->capacityMin);
        self::assertSame(150, $card->capacityMax);
        self::assertSame('Stäfa', $card->place->townName);
        self::assertSame('Am Zürichsee.', $card->summary);
        self::assertSame([], $card->photos);
    }

    public function test_a_card_is_recommended_while_a_report_about_the_venue_is_published(): void
    {
        $today = $this->venue('Heute');
        $drafts = $this->venue('Entwurf');
        $tomorrow = $this->venue('Morgen');
        ExpertReports::insert($this->connection, $today, '2026-10-30', 'heute');
        ExpertReports::insert($this->connection, $today, null, 'heute-entwurf');
        ExpertReports::insert($this->connection, $drafts, null, 'entwurf');
        ExpertReports::insert($this->connection, $tomorrow, '2026-10-31', 'morgen');
        $recommended = static fn (array $cards): array => array_map(
            static fn (ListingCard $card): string => $card->name,
            array_values(array_filter($cards, static fn (ListingCard $card): bool => $card->expertRecommended)),
        );

        self::assertSame(['Heute'], $recommended($this->query()->results(SearchCriteria::none(), 'de')->cards));
        // 23:30 UTC on 30 October is already 31 October in Zurich.
        $numbers = [$today->number(), $drafts->number(), $tomorrow->number()];
        self::assertSame(['Heute', 'Morgen'], $recommended($this->query('2026-10-30 23:30:00')->cardsByNumbers($numbers, 'de')));
    }

    public function test_photos_are_the_first_eight_venue_photos(): void
    {
        $venue = $this->venue('Mit Fotos', change: static fn (Venue $venue) => $venue->changePackage(Package::Standard, null));
        $photos = [];
        for ($position = 10; $position >= 1; --$position) {
            $photos[$position] = VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position]);
        }
        VenuePhotoTranslationFactory::createOne(['photo' => $photos[1], 'alt' => 'Seeterrasse']);
        $room = RoomFactory::createOne(['venue' => $venue]);
        VenuePhotoFactory::createOne(['venue' => $venue, 'room' => $room, 'position' => 1]);

        $card = $this->query()->results(SearchCriteria::none(), 'de')->cards[0];

        self::assertCount(8, $card->photos);
        self::assertSame(range(1, 8), array_map(static fn ($photo): int => $photo->position, $card->photos));
        self::assertSame($photos[1]->id(), $card->photos[0]->photoId);
        self::assertSame($photos[1]->originalPath(), $card->photos[0]->originalPath);
        self::assertSame($venue->number(), $card->photos[0]->venueNumber);
        self::assertSame('Seeterrasse', $card->photos[0]->alt);
        self::assertNull($card->photos[1]->alt);

        $hasMediaColumns = (bool) $this->connection->fetchOne(
            "SELECT count(*) FROM information_schema.columns WHERE table_name = 'venue_photos' AND column_name = 'width'",
        );
        foreach ($card->photos as $photo) {
            if ($hasMediaColumns) {
                // The media cycle's columns are NOT NULL, so every photo carries its variants.
                self::assertNotNull($photo->width);
                self::assertNotNull($photo->height);
                self::assertNotNull($photo->dominantColor);
                self::assertNotNull($photo->variants);
                self::assertTrue($photo->hasVariants());
            } else {
                self::assertNull($photo->width);
                self::assertNull($photo->height);
                self::assertNull($photo->dominantColor);
                self::assertNull($photo->variants);
                self::assertFalse($photo->hasVariants());
            }
        }
    }

    public function test_first_is_the_head_of_the_listing_with_its_own_photo_limit(): void
    {
        for ($i = 0; $i < 6; ++$i) {
            $venue = $this->venue('Venue '.$i);
            VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 1]);
            VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 2]);
        }
        $paid = $this->venue('Bezahlt', change: static fn (Venue $venue) => $venue->changePackage(Package::Premium, null));
        for ($position = 1; $position <= 9; ++$position) {
            VenuePhotoFactory::createOne(['venue' => $paid, 'position' => $position]);
        }

        $query = $this->query();
        $listing = $query->results(SearchCriteria::none(), 'de')->cards;
        $first = $query->first(3, 1, 'de');

        $numbers = static fn (array $cards): array => array_map(static fn (ListingCard $card): int => $card->number, $cards);
        self::assertSame($numbers(\array_slice($listing, 0, 3)), $numbers($first));
        self::assertSame($paid->number(), $first[0]->number);
        foreach ($first as $card) {
            self::assertCount(1, $card->photos);
            self::assertSame(1, $card->photos[0]->position);
        }
        self::assertCount(8, $listing[0]->photos);
    }

    public function test_first_of_nothing_is_an_empty_list(): void
    {
        self::assertSame([], $this->query()->first(3, 1, 'de'));
    }

    public function test_results_take_three_queries_and_two_for_an_empty_page(): void
    {
        $this->venue('Eins');
        $this->venue('Zwei');
        $query = $this->query();
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        $holder->reset();
        $page = $query->results(SearchCriteria::none(), 'de');
        self::assertCount(2, $page->cards);
        self::assertCount(3, $holder->getData()['default'] ?? []);

        $holder->reset();
        $empty = $query->results(SearchCriteria::none()->withPage(2), 'de');
        self::assertSame([], $empty->cards);
        self::assertCount(2, $holder->getData()['default'] ?? []);
    }

    public function test_all_is_every_match_in_the_order_of_the_pages_joined(): void
    {
        for ($i = 0; $i < 60; ++$i) {
            $venue = $this->venue('Venue '.$i, ['capacityMax' => 100], change: static fn (Venue $venue) => $venue->changePackage(Package::cases()[$i % \count(Package::cases())], null));
            if ($i < 3) {
                VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 1]);
                VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 2]);
            }
        }
        $this->venue('Zu klein', ['capacityMax' => 20]);
        $criteria = $this->criteria('capacity_min=80');

        $query = $this->query();
        $ids = static fn (array $cards): array => array_map(static fn (ListingCard $card): string => $card->id, $cards);
        $paged = [...$ids($query->results($criteria, 'de')->cards), ...$ids($query->results($criteria->withPage(2), 'de')->cards)];
        $all = $query->all($criteria, 'de');

        self::assertCount(60, $all->cards);
        self::assertSame($paged, $ids($all->cards));
        self::assertSame(60, $all->total);
        self::assertSame(1, $all->page);
        self::assertSame(60, $all->perPage);
        self::assertSame(1, $all->lastPage);
        self::assertSame($ids($all->cards), $ids($query->all($criteria->withPage(2), 'de')->cards));

        $withPhotos = array_values(array_filter($all->cards, static fn (ListingCard $card): bool => [] !== $card->photos));
        self::assertCount(3, $withPhotos);
        foreach ($withPhotos as $card) {
            self::assertCount(1, $card->photos);
            self::assertSame(1, $card->photos[0]->position);
        }
        // Venue 0 is Gratis (one photo at most), Venue 1 Standard.
        self::assertCount(2, $this->byName($query->all($criteria, 'de', 2)->cards)['Venue 1']->photos);
    }

    public function test_all_takes_two_queries_and_one_for_an_empty_set(): void
    {
        $this->venue('Eins');
        $this->venue('Zwei');
        $query = $this->query();
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        $holder->reset();
        self::assertCount(2, $query->all(SearchCriteria::none(), 'de')->cards);
        self::assertCount(2, $holder->getData()['default'] ?? []);

        $holder->reset();
        $empty = $query->all($this->criteria('region=gibt-es-nicht'), 'de');
        self::assertSame([], $empty->cards);
        self::assertSame(0, $empty->total);
        self::assertSame(1, $empty->page);
        self::assertSame(1, $empty->lastPage);
        self::assertCount(1, $holder->getData()['default'] ?? []);
    }

    public function test_top_is_the_head_of_the_filtered_listing_with_the_total(): void
    {
        for ($i = 0; $i < 20; ++$i) {
            $venue = $this->venue('Venue '.$i, ['capacityMax' => 100], change: static fn (Venue $venue) => $venue->changePackage(Package::cases()[$i % \count(Package::cases())], null));
            VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 1]);
            VenuePhotoFactory::createOne(['venue' => $venue, 'position' => 2]);
        }
        $this->venue('Zu klein', ['capacityMax' => 20]);
        $criteria = $this->criteria('capacity_min=80');

        $query = $this->query();
        $ids = static fn (array $cards): array => array_map(static fn (ListingCard $card): string => $card->id, $cards);
        $top = $query->top($criteria->withPage(2), 12, 'de');

        self::assertCount(12, $top->cards);
        self::assertSame(\array_slice($ids($query->results($criteria, 'de')->cards), 0, 12), $ids($top->cards));
        self::assertSame(20, $top->total);
        self::assertSame($query->count($criteria), $top->total);
        self::assertSame(1, $top->page);
        foreach ($top->cards as $card) {
            self::assertCount(1, $card->photos);
            self::assertSame(1, $card->photos[0]->position);
        }

        $empty = $query->top($this->criteria('region=gibt-es-nicht'), 12, 'de');
        self::assertSame([], $empty->cards);
        self::assertSame(0, $empty->total);
    }

    public function test_cards_by_numbers_keep_the_given_order(): void
    {
        $first = $this->venue('Erste');
        $second = $this->venue('Zweite');
        $third = $this->venue('Dritte');

        $cards = $this->query()->cardsByNumbers([$third->number(), 2147483647, $first->number(), $second->number()], 'de');

        self::assertSame(['Dritte', 'Erste', 'Zweite'], array_map(static fn (ListingCard $card): string => $card->name, $cards));
    }

    public function test_cards_by_numbers_drop_unpublished_and_untranslated(): void
    {
        $published = $this->venue('Publiziert');
        $draft = $this->venue('Entwurf', ['status' => VenueStatus::Unpublished]);
        $untranslated = VenueFactory::createOne(['name' => 'Ohne Deutsch']);
        VenueTranslationFactory::createOne(['venue' => $untranslated, 'locale' => 'fr']);
        $withoutAny = VenueFactory::createOne(['name' => 'Ohne Übersetzung']);

        $cards = $this->query()->cardsByNumbers([$draft->number(), $untranslated->number(), $withoutAny->number(), $published->number()], 'de');

        self::assertSame([$published->number()], array_map(static fn (ListingCard $card): int => $card->number, $cards));
    }

    public function test_cards_by_numbers_of_nothing_runs_no_query(): void
    {
        $query = $this->query();
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        $holder->reset();
        self::assertSame([], $query->cardsByNumbers([], 'de'));
        self::assertCount(0, $holder->getData()['default'] ?? []);
    }

    public function test_cards_by_numbers_take_two_queries(): void
    {
        $first = $this->venue('Eins');
        $second = $this->venue('Zwei');
        $query = $this->query();
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        $holder->reset();
        self::assertCount(2, $query->cardsByNumbers([$first->number(), $second->number()], 'de'));
        self::assertCount(2, $holder->getData()['default'] ?? []);
    }

    public function test_cards_by_numbers_carry_their_photos(): void
    {
        $venue = $this->venue('Mit Bildern', change: static fn (Venue $venue) => $venue->changePackage(Package::Standard, null));
        foreach ([1, 2] as $position) {
            VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position]);
        }

        $cards = $this->query()->cardsByNumbers([$venue->number()], 'de');

        self::assertCount(2, $cards[0]->photos);
    }

    public function test_cards_by_numbers_take_a_photo_limit(): void
    {
        $venue = $this->venue('Mit drei Bildern');
        foreach ([1, 2, 3] as $position) {
            VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position]);
        }

        $cards = $this->query()->cardsByNumbers([$venue->number()], 'de', 1);

        self::assertCount(1, $cards[0]->photos);
    }

    public function test_a_card_shows_no_more_photos_than_the_package_allows(): void
    {
        $gratis = $this->venue('Gratis');
        $standard = $this->venue('Standard', change: static fn (Venue $venue) => $venue->changePackage(Package::Standard, null));
        $gratisPhotos = [];
        foreach ([3, 2, 1] as $position) {
            $gratisPhotos[$position] = VenuePhotoFactory::createOne(['venue' => $gratis, 'position' => $position]);
            VenuePhotoFactory::createOne(['venue' => $standard, 'position' => $position]);
        }

        $cards = $this->byName($this->query()->results(SearchCriteria::none(), 'de')->cards);

        self::assertCount(1, $cards['Gratis']->photos);
        self::assertSame($gratisPhotos[1]->id(), $cards['Gratis']->photos[0]->photoId);
        self::assertSame([1, 2, 3], array_map(static fn ($photo): int => $photo->position, $cards['Standard']->photos));
    }

    /**
     * @param list<string> $expectedNames
     */
    private function assertMatches(array $expectedNames, string $queryString): void
    {
        $criteria = $this->criteria($queryString);
        $query = $this->query();
        $page = $query->results($criteria, 'de');
        $names = array_map(static fn (ListingCard $card): string => $card->name, $page->cards);
        sort($names);

        self::assertSame($expectedNames, $names, $queryString);
        self::assertSame(\count($expectedNames), $query->count($criteria), $queryString);
        self::assertSame($page->total, $query->count($criteria), $queryString);
    }

    private function criteria(string $queryString): SearchCriteria
    {
        parse_str($queryString, $parameters);
        /** @var array<string, mixed> $parameters */
        /** @var InputBag<string> $bag */
        $bag = new InputBag($parameters);

        return SearchCriteria::fromQuery($bag, $this->known);
    }

    private function query(string $now = self::NOW): ListingQuery
    {
        $locale = self::enabledLocale();

        return new ListingQuery($this->connection, new TranslationJoin($locale), $locale, new MockClock($now, 'UTC'));
    }

    /**
     * Built by hand like the query (read models are built by hand in their tests).
     */
    public static function enabledLocale(): EnabledLocale
    {
        $enabled = self::getContainer()->getParameter('kernel.enabled_locales');
        $default = self::getContainer()->getParameter('kernel.default_locale');
        self::assertIsArray($enabled);
        self::assertIsString($default);

        return new EnabledLocale(array_values(array_filter($enabled, \is_string(...))), $default);
    }

    /**
     * A published venue with a German translation.
     *
     * @param array<string, mixed>             $attributes
     * @param list<array{TermGroup, string}>   $terms
     * @param array{?string, ?string, ?string} $distances  station, highway, airport km
     * @param array{int, ?int}|null            $rooms      room count, largest m²
     * @param (callable(Venue): void)|null     $change     applied before the venue is stored
     */
    private function venue(string $name, array $attributes = [], array $terms = [], array $distances = [null, null, null], ?array $rooms = null, ?callable $change = null): Venue
    {
        $factory = VenueFactory::new();
        if (null !== $change) {
            $factory = $factory->afterInstantiate($change(...));
        }
        if ([null, null, null] !== $distances) {
            $factory = $factory->afterInstantiate(static fn (Venue $venue) => $venue->changeDistances($distances[0], null, $distances[1], null, $distances[2], null));
        }
        if (null !== $rooms) {
            $factory = $factory->withRoomFacts(...$rooms);
        }
        $venue = $factory->create(['name' => $name] + $attributes);
        VenueTranslationFactory::createOne(['venue' => $venue]);
        foreach ($terms as [$group, $code]) {
            VenueTermFactory::new()->term($group, $code)->create(['venue' => $venue]);
        }

        return $venue;
    }

    /**
     * @return array{?string, ?string, ?string}
     */
    private function distances(int $slot, string $km): array
    {
        return [0 === $slot ? $km : null, 1 === $slot ? $km : null, 2 === $slot ? $km : null];
    }

    /**
     * The venue_regions rows a rule would give, written by SQL: a factory venue has none.
     *
     * @param non-empty-list<string> $slugs the first is the primary region
     */
    private function inRegions(Venue $venue, array $slugs): void
    {
        $rows = $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, 'rule', slug = :primary FROM regions WHERE slug IN (:slugs)",
            ['venue' => $venue->id(), 'primary' => $slugs[0], 'slugs' => $slugs],
            ['slugs' => ArrayParameterType::STRING],
        );
        self::assertSame(\count($slugs), $rows);
    }

    private function town(string $name): Town
    {
        $town = repository(Town::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Town::class, $town);

        return $town;
    }

    /**
     * @param list<ListingCard> $cards
     *
     * @return array<string, ListingCard>
     */
    private function byName(array $cards): array
    {
        return array_column(array_map(static fn (ListingCard $card): array => ['name' => $card->name, 'card' => $card], $cards), 'card', 'name');
    }
}
