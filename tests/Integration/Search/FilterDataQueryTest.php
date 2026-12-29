<?php

declare(strict_types=1);

namespace App\Tests\Integration\Search;

use App\Factory\VenueFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Search\ReadModel\FilterDataQuery;
use App\Search\ReadModel\SearchCriteria;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * What FilterDataQuery counts as data: published venues only, the Access thresholds, and the
 * two memoized statements. Each test runs in a rolled-back transaction.
 */
final class FilterDataQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const KEYS = ['place', 'town', 'access.station', 'price.moderate', 'price.medium', 'price.exclusive', 'curfew', 'party', 'kids', 'menu'];

    private EntityManagerInterface $em;
    private Connection $connection;
    private FilterDataQuery $query;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $this->query = new FilterDataQuery($this->connection, ListingQueryTest::enabledLocale());
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function keys(): iterable
    {
        foreach (self::KEYS as $key) {
            yield $key => [$key];
        }
    }

    #[DataProvider('keys')]
    public function test_no_venues_means_no_data(string $key): void
    {
        self::assertFalse($this->query->has($key));
    }

    /**
     * @return iterable<string, array{string, string|null, string|null, string|null, bool}>
     */
    public static function distances(): iterable
    {
        yield 'station at the threshold' => ['access.station', '1.0', null, null, true];
        yield 'station beyond it' => ['access.station', '1.1', null, null, false];
        yield 'station unknown' => ['access.station', null, '1.0', '1.0', false];
    }

    #[DataProvider('distances')]
    public function test_access_means_a_venue_within_the_threshold(string $key, ?string $station, ?string $highway, ?string $airport, bool $expected): void
    {
        $this->venue(static fn (Venue $venue) => $venue->changeDistances($station, null === $station ? null : 'Bahnhof', $highway, null, $airport, null));

        self::assertSame($expected, $this->query->has($key));
    }

    #[DataProvider('removedKeys')]
    public function test_a_removed_filter_is_unknown(string $key): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->query->has($key);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function removedKeys(): iterable
    {
        foreach (['rooms', 'area', 'height', 'access.highway', 'access.airport'] as $key) {
            yield $key => [$key];
        }
    }

    public function test_a_price_level_needs_a_venue_that_shows_prices(): void
    {
        $this->venue(static fn (Venue $venue) => $venue->changePriceLevel(PriceLevel::Moderate));
        $this->venue(static function (Venue $venue): void {
            $venue->changePriceLevel(PriceLevel::Medium);
            $venue->changePackage(Package::Premium, null);
        });
        self::assertFalse($this->query->has('price.moderate'), 'A Gratis venue does not show its price level (D-035).');
        self::assertTrue($this->query->has('price.medium'));
        self::assertFalse($this->query->has('price.exclusive'));

        $this->venue(static function (Venue $venue): void {
            $venue->changePriceLevel(PriceLevel::Moderate);
            $venue->changePackage(Package::Standard, null);
        });
        $this->query->reset();

        self::assertTrue($this->query->has('price.moderate'));
    }

    public function test_party_needs_a_venue_that_allows_one(): void
    {
        $this->venue();
        $this->venue(static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::No, null, null, null));
        self::assertFalse($this->query->has('party'));

        $this->venue(static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::Limited, null, null, null));
        $this->query->reset();

        self::assertTrue($this->query->has('party'));
    }

    public function test_kids_needs_a_kids_room_or_a_playground(): void
    {
        VenueTermFactory::new()->term(TermGroup::Amenity, 'overnight')->create(['venue' => $this->venue()]);
        self::assertFalse($this->query->has('kids'));

        VenueTermFactory::new()->term(TermGroup::Surroundings, 'playground')->create(['venue' => $this->venue()]);
        $this->query->reset();
        self::assertTrue($this->query->has('kids'));
    }

    public function test_menu_needs_a_venue_that_shows_a_menu_price(): void
    {
        $this->venue(static function (Venue $venue): void {
            $venue->changePriceLevel(PriceLevel::Moderate);
            $venue->changePackage(Package::Standard, null);
        });
        $this->venue(static fn (Venue $venue) => $venue->changePrices(null, null, 9_500, null, null, null));
        self::assertFalse($this->query->has('menu'), 'A Gratis venue does not show its menu price (D-035).');

        $this->venue(static function (Venue $venue): void {
            $venue->changePrices(null, null, 9_500, null, null, null);
            $venue->changePackage(Package::Standard, null);
        });
        $this->query->reset();

        self::assertTrue($this->query->has('menu'));
    }

    public function test_curfew_needs_a_venue_that_stated_it_has_none(): void
    {
        $this->venue();
        $this->venue(static fn (Venue $venue) => $venue->describePartyRules(null, true, null, null));
        self::assertFalse($this->query->has('curfew'), 'NULL and TRUE are no data.');

        $this->venue(static fn (Venue $venue) => $venue->describePartyRules(null, false, null, null));
        $this->query->reset();

        self::assertTrue($this->query->has('curfew'));
    }

    public function test_a_code_outside_filter_codes_never_shows(): void
    {
        $venue = $this->venue();
        foreach (['tent', 'overnight', 'wheelchair_access'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Amenity, $code)->create(['venue' => $venue]);
        }
        VenueTermFactory::new()->term(TermGroup::Usage, 'multiple_weddings')->create(['venue' => $venue]);

        self::assertSame(['overnight', 'wheelchair_access'], $this->query->terms(TermGroup::Amenity));
        self::assertSame([], $this->query->terms(TermGroup::Usage));
    }

    public function test_an_active_listed_code_without_data_is_kept(): void
    {
        self::assertSame(['lake_view'], $this->query->terms(TermGroup::Amenity, ['lake_view']));
        self::assertSame(['exclusive'], $this->query->terms(TermGroup::Usage, ['exclusive']));
    }

    public function test_usage_offers_only_exclusive(): void
    {
        VenueTermFactory::new()->term(TermGroup::Usage, 'exclusive')->create(['venue' => $this->venue()]);

        self::assertSame(['exclusive'], $this->query->terms(TermGroup::Usage));
    }

    public function test_dining_offers_only_vegan_halal_and_kosher(): void
    {
        $venue = $this->venue();
        foreach (['vegetarian', 'vegan', 'gluten_free', 'kosher', 'halal'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Dining, $code)->create(['venue' => $venue]);
        }

        $offered = $this->query->terms(TermGroup::Dining);
        sort($offered);
        self::assertSame(['halal', 'kosher', 'vegan'], $offered);
    }

    public function test_the_removed_codes_of_surroundings_and_ceremony_never_show(): void
    {
        $venue = $this->venue();
        foreach (['garden', 'terrace', 'playground', 'outdoor_apero'] as $code) { // spa_wellness is deleted since #83
            VenueTermFactory::new()->term(TermGroup::Surroundings, $code)->create(['venue' => $venue]);
        }
        foreach (['chapel', 'church_nearby', 'rain_alternative'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Ceremony, $code)->create(['venue' => $venue]);
        }

        self::assertSame(['garden'], $this->query->terms(TermGroup::Surroundings));
        self::assertSame(['chapel'], $this->query->terms(TermGroup::Ceremony));
    }

    public function test_free_ceremony_has_data_when_a_venue_has_it_outdoors_only(): void
    {
        VenueTermFactory::new()->term(TermGroup::Ceremony, 'free_ceremony_outdoor')->create(['venue' => $this->venue()]);

        self::assertSame(['free_ceremony', 'free_ceremony_outdoor'], $this->query->terms(TermGroup::Ceremony));
    }

    public function test_free_ceremony_indoors_is_no_data_for_outdoors(): void
    {
        VenueTermFactory::new()->term(TermGroup::Ceremony, 'free_ceremony')->create(['venue' => $this->venue()]);

        self::assertSame(['free_ceremony'], $this->query->terms(TermGroup::Ceremony));
    }

    public function test_dogs_allowed_is_offered(): void
    {
        VenueTermFactory::new()->term(TermGroup::Amenity, 'dogs_allowed')->create(['venue' => $this->venue()]);

        self::assertSame(['dogs_allowed'], $this->query->terms(TermGroup::Amenity));
    }

    public function test_filter_codes_exist_in_the_vocabulary(): void
    {
        foreach (SearchCriteria::FILTER_CODES as $group => $codes) {
            $known = $this->connection->fetchFirstColumn('SELECT code FROM taxonomy_terms WHERE term_group = ?', [$group]);
            $aliases = SearchCriteria::ALIAS_CODES[$group] ?? [];

            self::assertSame([], array_values(array_diff($codes, $known, $aliases)), $group);
            self::assertSame([], array_values(array_intersect($aliases, $known)), $group.': an alias has no vocabulary row.');
        }
    }

    /**
     * @return iterable<string, array{?Catering, list<string>}>
     */
    public static function caterings(): iterable
    {
        yield 'in house only' => [Catering::InHouse, ['outdoor_dining', 'wheelchair_access']];
        yield 'in house or own' => [Catering::InHouseOrOwn, ['outdoor_dining', 'external_caterers', 'wheelchair_access']];
        yield 'own only' => [Catering::OwnOnly, ['outdoor_dining', 'external_caterers', 'wheelchair_access']];
        yield 'fixed partner' => [Catering::FixedPartner, ['outdoor_dining', 'wheelchair_access']];
        yield 'unknown' => [null, ['outdoor_dining', 'wheelchair_access']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('caterings')]
    public function test_external_caterers_has_data_by_the_catering_and_sits_at_its_old_place(?Catering $catering, array $expected): void
    {
        $venue = $this->venue(static fn (Venue $venue) => $venue->describeCatering($catering, null));
        foreach (['wheelchair_access', 'outdoor_dining'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Amenity, $code)->create(['venue' => $venue]);
        }

        self::assertSame($expected, $this->query->terms(TermGroup::Amenity));
    }

    public function test_an_active_external_caterers_without_data_is_kept(): void
    {
        $this->venue(static fn (Venue $venue) => $venue->describeCatering(Catering::InHouse, null));

        self::assertSame(['external_caterers'], $this->query->terms(TermGroup::Amenity, ['external_caterers']));
    }

    public function test_an_unpublished_own_caterer_venue_is_no_data(): void
    {
        $draft = VenueFactory::new()->withCatering(Catering::OwnOnly)->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $draft]);

        self::assertSame([], $this->query->terms(TermGroup::Amenity));
    }

    public function test_an_unpublished_venue_counts_for_nothing(): void
    {
        $venue = VenueFactory::new()->afterInstantiate(static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::Yes, false, null, null))->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Setting, 'lake')->create(['venue' => $venue]);

        self::assertFalse($this->query->has('party'));
        self::assertSame([], $this->query->terms(TermGroup::Setting));
    }

    public function test_a_venue_without_a_default_locale_translation_counts_for_nothing(): void
    {
        $venue = VenueFactory::new()->afterInstantiate(static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::Yes, false, null, null))->create();
        VenueTermFactory::new()->term(TermGroup::Setting, 'lake')->create(['venue' => $venue]);

        self::assertFalse($this->query->has('party'));
        self::assertSame([], $this->query->terms(TermGroup::Setting));
    }

    public function test_published_venues_without_coordinates_are_no_data(): void
    {
        DetailVenues::withoutPlace();
        DetailVenues::inCantonOnly();

        self::assertFalse($this->query->has('place'));
        self::assertFalse($this->query->has('town'));
    }

    public function test_coordinates_without_a_town_are_place_data_but_no_town(): void
    {
        DetailVenues::inCantonWithPin('47.3769', '8.5417');

        self::assertTrue($this->query->has('place'));
        self::assertFalse($this->query->has('town'));
    }

    public function test_an_unpublished_venue_with_a_town_is_no_data(): void
    {
        VenueTranslationFactory::createOne(['venue' => VenueFactory::createOne(['town' => DetailVenues::town('Bern'), 'status' => VenueStatus::Unpublished])]);

        self::assertFalse($this->query->has('place'));
    }

    public function test_a_published_venue_with_a_town_is_data(): void
    {
        DetailVenues::minimal();

        self::assertTrue($this->query->has('place'));
        self::assertTrue($this->query->has('town'));
    }

    public function test_a_second_call_runs_no_query_and_reset_asks_again(): void
    {
        $holder = $this->holder();
        self::assertFalse($this->query->has('place'));
        DetailVenues::minimal();

        $holder->reset();
        self::assertFalse($this->query->has('place'));
        self::assertCount(0, $holder->getData()['default'] ?? []);

        $this->query->reset();
        self::assertTrue($this->query->has('place'));
    }

    public function test_all_keys_take_one_query_and_reset_asks_again(): void
    {
        $holder = $this->holder();

        $holder->reset();
        foreach (self::KEYS as $key) {
            self::assertFalse($this->query->has($key));
        }
        self::assertCount(1, $holder->getData()['default'] ?? []);

        $this->venue(static fn (Venue $venue) => $venue->describePartyRules(PartyAllowed::Yes, null, null, null));
        $holder->reset();
        self::assertFalse($this->query->has('party'), 'The answer is memoized.');
        self::assertCount(0, $holder->getData()['default'] ?? []);

        $this->query->reset();
        self::assertTrue($this->query->has('party'));
        self::assertCount(1, $holder->getData()['default'] ?? []);
    }

    public function test_terms_without_data_are_left_out(): void
    {
        $this->venue();

        self::assertSame([], $this->query->terms(TermGroup::Setting));
        self::assertSame([], $this->query->terms(TermGroup::Kind));
        self::assertSame([], $this->query->terms(TermGroup::Style));
    }

    public function test_terms_come_in_vocabulary_order(): void
    {
        $venue = $this->venue();
        foreach (['vintage', 'modern', 'romantic', 'historic'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Style, $code)->create(['venue' => $venue]);
        }

        self::assertSame(['romantic', 'modern', 'historic', 'vintage'], $this->query->terms(TermGroup::Style));
    }

    public function test_a_kind_has_data_as_a_main_kind_and_as_a_further_kind(): void
    {
        $venue = $this->venue(static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Special));
        foreach (['winery', 'castle', 'hotel'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Kind, $code)->create(['venue' => $venue]);
        }
        $this->venue(static fn (Venue $venue) => $venue->changeMainKind(VenueKind::Hall));

        self::assertSame(['hall', 'hotel', 'castle', 'winery', 'special'], $this->query->terms(TermGroup::Kind));
    }

    public function test_the_main_kind_of_an_unpublished_venue_is_no_data(): void
    {
        $draft = VenueFactory::new()->mainKind(VenueKind::Ship)->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $draft]);
        VenueFactory::new()->mainKind(VenueKind::Villa)->create();

        self::assertSame([], $this->query->terms(TermGroup::Kind), 'Unpublished, and published without a translation.');
    }

    public function test_an_active_code_without_data_is_kept_in_vocabulary_order(): void
    {
        VenueTermFactory::new()->term(TermGroup::Kind, 'hotel')->create(['venue' => $this->venue()]);

        self::assertSame(['hall', 'hotel', 'ship'], $this->query->terms(TermGroup::Kind, ['ship', 'hall']));
    }

    public function test_all_groups_take_one_query_and_reset_asks_again(): void
    {
        $holder = $this->holder();

        $holder->reset();
        self::assertSame([], $this->query->terms(TermGroup::Setting));
        self::assertSame([], $this->query->terms(TermGroup::Infrastructure));
        self::assertSame([], $this->query->terms(TermGroup::Surroundings));
        self::assertCount(1, $holder->getData()['default'] ?? []);

        VenueTermFactory::new()->term(TermGroup::Setting, 'lake')->create(['venue' => $this->venue()]);
        self::assertSame([], $this->query->terms(TermGroup::Setting), 'The answer is memoized.');

        $this->query->reset();
        self::assertSame(['lake'], $this->query->terms(TermGroup::Setting));
    }

    public function test_a_group_that_is_no_listing_filter_has_no_terms(): void
    {
        VenueTermFactory::new()->term(TermGroup::Language, 'de')->create(['venue' => $this->venue()]);

        self::assertSame([], $this->query->terms(TermGroup::Language));
        self::assertSame([], $this->query->terms(TermGroup::Language, ['de']));
    }

    public function test_an_unknown_filter_throws(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown filter "rooom".');

        $this->query->has('rooom');
    }

    /**
     * A published venue with a default-locale translation.
     *
     * @param (callable(Venue): void)|null $change applied before the venue is stored
     */
    private function venue(?callable $change = null): Venue
    {
        $factory = VenueFactory::new();
        $venue = (null === $change ? $factory : $factory->afterInstantiate($change(...)))->create();
        VenueTranslationFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    private function holder(): BacktraceDebugDataHolder
    {
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        return $holder;
    }
}
