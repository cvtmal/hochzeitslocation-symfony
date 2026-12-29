<?php

declare(strict_types=1);

namespace App\Tests\Unit\Search;

use App\Geo\ValueObject\Canton;
use App\Search\ReadModel\KnownTerms;
use App\Search\ReadModel\SearchCriteria;
use App\Search\ValueObject\GuestBand;
use App\Venues\ValueObject\Access;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\TermGroup;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\InputBag;

final class SearchCriteriaTest extends TestCase
{
    private const TOWN = '0198a3c4-6b1e-7f3a-9c2d-1e4f5a6b7c8d';

    private KnownTerms $known;

    protected function setUp(): void
    {
        $this->known = KnownTerms::of([
            'setting' => ['city', 'lake', 'countryside'],
            'kind' => ['castle', 'farm_barn', 'hotel'],
            'style' => ['rustic', 'modern'],
            'building' => ['castle', 'farm'],
            'infrastructure' => ['wifi', 'air_conditioning'],
            'technology' => ['projector_screen'],
            'surroundings' => ['garden', 'spa_wellness', 'playground'],
            'ceremony' => ['chapel', 'free_ceremony', 'free_ceremony_outdoor', 'church_nearby'],
            'amenity' => ['overnight', 'lake_view', 'tent', 'panorama', 'kids_room', 'dogs_allowed'],
            'usage' => ['exclusive', 'multiple_weddings'],
            'dining' => ['vegan', 'halal', 'kosher', 'vegetarian'],
        ]);
    }

    public function test_a_full_state_survives_the_url_round_trip(): void
    {
        $criteria = $this->fromUrl(
            'canton=zh&place='.self::TOWN.'&radius=12&guests=100&region=zuerich&capacity_min=80&q=Gasthof%20M%C3%BCller'
            .'&setting[]=lake&setting[]=countryside&access[]=station&kind[]=farm_barn&kind[]=castle&style[]=rustic'
            .'&surroundings[]=garden&dining[]=vegan&dining[]=halal&party=1&kids=1&menu=120&page=3',
        );

        self::assertSame(Canton::ZH, $criteria->canton);
        self::assertSame(self::TOWN, $criteria->place);
        self::assertSame(12, $criteria->radius);
        self::assertSame(GuestBand::UpTo100, $criteria->guests);
        self::assertSame(['zuerich'], $criteria->regions);
        self::assertSame(80, $criteria->capacityMin);
        self::assertSame('Gasthof Müller', $criteria->q);
        self::assertSame(['countryside', 'lake'], $criteria->termCodes(TermGroup::Setting));
        self::assertSame([Access::Station], $criteria->access);
        self::assertSame(['castle', 'farm_barn'], $criteria->termCodes(TermGroup::Kind));
        self::assertSame(['rustic'], $criteria->termCodes(TermGroup::Style));
        self::assertSame(['halal', 'vegan'], $criteria->termCodes(TermGroup::Dining));
        self::assertTrue($criteria->party);
        self::assertTrue($criteria->kids);
        self::assertSame(120, $criteria->menu);
        self::assertSame(3, $criteria->page);

        $again = $this->fromUrl(http_build_query($criteria->toQuery()));
        self::assertEquals($criteria, $again);
        self::assertSame($criteria->toQuery(), $again->toQuery());
        self::assertSame(
            ['canton', 'place', 'radius', 'guests', 'region', 'capacity_min', 'q', 'setting', 'access', 'kind', 'style', 'surroundings', 'dining', 'party', 'kids', 'menu', 'page'],
            array_keys($criteria->toQuery()),
        );
    }

    public function test_the_wedding_filters_survive_the_url_round_trip_in_canonical_order(): void
    {
        $criteria = $this->fromUrl(
            'page=2&menu=80&kids=1&party=1&curfew=none&price[]=moderate&dining[]=kosher&usage[]=exclusive'
            .'&amenity[]=overnight&amenity[]=lake_view&ceremony[]=free_ceremony&ceremony[]=chapel&surroundings[]=garden',
        );

        self::assertSame(['chapel', 'free_ceremony'], $criteria->termCodes(TermGroup::Ceremony));
        self::assertSame(['lake_view', 'overnight'], $criteria->termCodes(TermGroup::Amenity));
        self::assertSame(['exclusive'], $criteria->termCodes(TermGroup::Usage));
        self::assertSame(['kosher'], $criteria->termCodes(TermGroup::Dining));
        self::assertSame([PriceLevel::Moderate], $criteria->prices);
        self::assertTrue($criteria->noCurfew);
        self::assertSame(
            ['surroundings', 'ceremony', 'amenity', 'usage', 'dining', 'price', 'curfew', 'party', 'kids', 'menu', 'page'],
            array_keys($criteria->toQuery()),
        );

        $again = $this->fromUrl(http_build_query($criteria->toQuery()));
        self::assertEquals($criteria, $again);
        self::assertSame($criteria->toQuery(), $again->toQuery());
    }

    public function test_free_ceremony_outdoor_and_dogs_allowed_survive_the_url_round_trip(): void
    {
        $criteria = $this->fromUrl('amenity[]=dogs_allowed&ceremony[]=free_ceremony_outdoor&ceremony[]=free_ceremony');

        self::assertSame(['free_ceremony', 'free_ceremony_outdoor'], $criteria->termCodes(TermGroup::Ceremony));
        self::assertSame(['dogs_allowed'], $criteria->termCodes(TermGroup::Amenity));
        self::assertSame(
            ['ceremony' => ['free_ceremony', 'free_ceremony_outdoor'], 'amenity' => ['dogs_allowed']],
            $criteria->toQuery(),
        );

        $again = $this->fromUrl(http_build_query($criteria->toQuery()));
        self::assertEquals($criteria, $again);
        self::assertSame($criteria->toQuery(), $again->toQuery());
    }

    public function test_external_caterers_is_an_alias_kept_without_a_vocabulary_row(): void
    {
        // #83: the term is gone (no KnownTerms row here), the URL value stays and filters on venues.catering.
        $criteria = $this->fromUrl('amenity[]=external_caterers&amenity[]=overnight');

        self::assertSame(['external_caterers', 'overnight'], $criteria->termCodes(TermGroup::Amenity));
        self::assertSame(['amenity' => ['external_caterers', 'overnight']], $criteria->toQuery());
        self::assertTrue(SearchCriteria::isAlias(TermGroup::Amenity, 'external_caterers'));
        self::assertFalse(SearchCriteria::isAlias(TermGroup::Amenity, 'overnight'));
        self::assertFalse(SearchCriteria::isAlias(TermGroup::Usage, 'external_caterers'));
        self::assertSame([], $this->fromUrl('usage[]=external_caterers')->toQuery(), 'An alias holds only in its own group.');
        self::assertEquals($criteria, $this->fromUrl(http_build_query($criteria->toQuery())));
    }

    public function test_every_alias_is_a_filter_code(): void
    {
        foreach (SearchCriteria::ALIAS_CODES as $group => $codes) {
            foreach ($codes as $code) {
                self::assertTrue(SearchCriteria::offers(TermGroup::from($group), $code), $group.'.'.$code);
            }
        }
    }

    public function test_a_url_without_the_wedding_filters_keeps_its_query(): void
    {
        $query = 'canton=zh&place=8712&radius=12&guests=100&q=See&setting%5B0%5D=lake&access%5B0%5D=station&kind%5B0%5D=farm_barn&style%5B0%5D=modern'
            .'&surroundings%5B0%5D=garden&page=3';

        self::assertSame($query, http_build_query($this->fromUrl($query)->toQuery()));
    }

    public function test_building_in_the_query_string_is_ignored(): void
    {
        $criteria = $this->fromUrl('building[]=castle&kind[]=hotel&building=farm');

        self::assertSame(['kind' => ['hotel']], $criteria->toQuery());
        self::assertEquals(SearchCriteria::none(), $this->fromUrl('building[]=castle'));
    }

    /**
     * A kind landing page stands for `kind[]` (LandingPage::facetQuery()), which ListingController
     * merges over the query string: the codec reads it like any other parameter.
     */
    public function test_a_kind_from_a_landing_path_is_kept_and_written(): void
    {
        /** @var InputBag<string> $bag */
        $bag = new InputBag(['kind' => ['castle', 'unknown']] + ['kind' => ['hotel'], 'building' => ['castle'], 'guests' => '100']);

        $criteria = SearchCriteria::fromQuery($bag, $this->known);

        self::assertSame(['castle'], $criteria->termCodes(TermGroup::Kind));
        self::assertSame(['guests' => '100', 'kind' => ['castle']], $criteria->toQuery());
        self::assertSame(['castle'], $criteria->withPage(2)->termCodes(TermGroup::Kind));
    }

    public function test_with_page_and_with_canton_keep_the_wedding_filters(): void
    {
        $criteria = $this->fromUrl('price[]=moderate&curfew=none&party=1&kids=1&menu=150');
        $expected = ['price' => ['moderate'], 'curfew' => 'none', 'party' => '1', 'kids' => '1', 'menu' => '150'];

        self::assertSame($expected + ['page' => '2'], $criteria->withPage(2)->toQuery());
        self::assertSame(['canton' => 'zh'] + $expected, $criteria->withCanton(Canton::ZH)->toQuery());
    }

    public function test_region_and_capacity_min_are_read_and_written_right_after_guests(): void
    {
        $criteria = $this->fromUrl('q=See&capacity_min=80&region=zuerich&guests=100&canton=zh');

        self::assertSame(['zuerich'], $criteria->regions);
        self::assertSame(80, $criteria->capacityMin);
        self::assertSame(
            ['canton' => 'zh', 'guests' => '100', 'region' => 'zuerich', 'capacity_min' => '80', 'q' => 'See'],
            $criteria->toQuery(),
        );
        self::assertSame(['region' => 'zuerich', 'capacity_min' => '80'], $this->fromUrl('region=zuerich&capacity_min=80')->toQuery());
        self::assertSame(['region' => 'am-rhein'], $this->fromUrl('region=am-rhein')->toQuery());
        self::assertSame(['region' => str_repeat('a', 64)], $this->fromUrl('region='.str_repeat('a', 64))->toQuery());
        self::assertSame(['capacity_min' => '1'], $this->fromUrl('capacity_min=1')->toQuery());
        self::assertSame(['capacity_min' => '5000'], $this->fromUrl('capacity_min=5000')->toQuery());
        self::assertSame([], SearchCriteria::none()->regions);
        self::assertNull(SearchCriteria::none()->capacityMin);
    }

    public function test_one_region_is_a_string_and_several_are_a_sorted_list(): void
    {
        self::assertSame(['region' => 'zuerich'], $this->fromUrl('region[]=zuerich')->toQuery());
        self::assertSame(['region' => 'zuerich'], $this->fromUrl('region[]=zuerich&region[]=zuerich')->toQuery());

        $criteria = $this->fromUrl('guests=100&region[]=zuerichsee&region[]=luzern&region[]=zuerich&region[]=luzern&capacity_min=80');
        self::assertSame(['luzern', 'zuerich', 'zuerichsee'], $criteria->regions);
        self::assertSame(
            ['guests' => '100', 'region' => ['luzern', 'zuerich', 'zuerichsee'], 'capacity_min' => '80'],
            $criteria->toQuery(),
        );
        self::assertSame($criteria->toQuery() + ['page' => '2'], $criteria->withPage(2)->toQuery());
        self::assertSame(['canton' => 'zh'] + $criteria->toQuery(), $criteria->withCanton(Canton::ZH)->toQuery());

        /** @var InputBag<string> $bag the shape Request::$query has */
        $bag = new InputBag($criteria->toQuery());
        self::assertEquals($criteria, SearchCriteria::fromQuery($bag, $this->known));
    }

    public function test_a_malformed_region_of_a_list_is_dropped_and_the_others_kept(): void
    {
        self::assertSame(
            ['region' => ['luzern', 'zuerich']],
            $this->fromUrl('region[]=zuerich&region[]=Z%C3%BCrich&region[]=&region[][]=bern&region[]='.str_repeat('a', 65).'&region[]=luzern')->toQuery(),
        );
    }

    public function test_at_most_twenty_regions_are_kept_and_malformed_ones_do_not_count(): void
    {
        $slugs = array_map(static fn (int $i): string => \sprintf('region-%02d', $i), range(1, 21));

        self::assertSame(
            \array_slice($slugs, 0, SearchCriteria::MAX_REGIONS),
            $this->fromUrl('region[]=-a&region[]='.implode('&region[]=', array_reverse($slugs)))->regions,
        );
    }

    public function test_region_and_capacity_min_survive_the_query_bag_round_trip(): void
    {
        $criteria = $this->fromUrl('region=zuerich&capacity_min=80&kind[]=castle');

        /** @var InputBag<string> $bag the shape Request::$query has */
        $bag = new InputBag($criteria->toQuery());

        self::assertEquals($criteria, SearchCriteria::fromQuery($bag, $this->known));
    }

    public function test_with_page_and_with_canton_keep_region_and_capacity_min(): void
    {
        $criteria = $this->fromUrl('region=zuerich&capacity_min=80');
        $expected = ['region' => 'zuerich', 'capacity_min' => '80'];

        self::assertSame($expected + ['page' => '2'], $criteria->withPage(2)->toQuery());
        self::assertSame(['canton' => 'zh'] + $expected, $criteria->withCanton(Canton::ZH)->toQuery());
    }

    public function test_an_invalid_region_or_capacity_min_is_dropped_and_the_other_kept(): void
    {
        self::assertSame(['capacity_min' => '80'], $this->fromUrl('region=Z%C3%BCrich&capacity_min=80')->toQuery());
        self::assertSame(['region' => 'zuerich'], $this->fromUrl('region=zuerich&capacity_min=5001')->toQuery());
    }

    public function test_every_price_level_filters_sorted_and_deduplicated(): void
    {
        $a = $this->fromUrl('price[]=moderate&price[]=exclusive&price[]=moderate&price[]=medium&price[]=cheap');
        $b = $this->fromUrl('price[]=medium&price[]=moderate&price[]=exclusive');

        self::assertSame(['price' => ['exclusive', 'medium', 'moderate']], $a->toQuery());
        self::assertSame($a->toQuery(), $b->toQuery());
        self::assertSame(['price' => ['medium']], $this->fromUrl('price[]=medium')->toQuery());
        self::assertSame([], $this->fromUrl('price[]=cheap')->toQuery());
    }

    public function test_a_scalar_price_is_a_one_element_list(): void
    {
        self::assertSame([PriceLevel::Moderate], $this->fromUrl('price=moderate')->prices);
    }

    public function test_only_station_access_filters(): void
    {
        self::assertSame(['access' => ['station']], $this->fromUrl('access[]=airport&access[]=station&access[]=highway')->toQuery());
        self::assertSame([], $this->fromUrl('access[]=airport&access[]=highway')->toQuery());
    }

    public function test_party_and_kids_take_only_the_scalar_one(): void
    {
        self::assertSame(['party' => '1', 'kids' => '1'], $this->fromUrl('kids=1&party=1')->toQuery());
        foreach (['yes', 'true', '0', '01', '', 'on'] as $value) {
            self::assertSame([], $this->fromUrl('party='.$value.'&kids='.$value)->toQuery(), $value);
        }
        self::assertSame([], $this->fromUrl('party[]=1&kids[]=1')->toQuery());
        self::assertFalse(SearchCriteria::none()->party);
        self::assertFalse(SearchCriteria::none()->kids);
    }

    public function test_menu_takes_whole_francs_from_one_to_a_thousand(): void
    {
        self::assertSame(['menu' => '1'], $this->fromUrl('menu=1')->toQuery());
        self::assertSame(['menu' => '1000'], $this->fromUrl('menu=1000')->toQuery());
        self::assertSame(['menu' => '95'], $this->fromUrl('menu=095')->toQuery());
        foreach (['0', '1001', '1.5', 'abc', '-80', '', '1e2'] as $value) {
            self::assertNull($this->fromUrl('menu='.$value)->menu, $value);
        }
        self::assertNull($this->fromUrl('menu[]=80')->menu);
        self::assertNull(SearchCriteria::none()->menu);
    }

    public function test_dining_filters_only_vegan_halal_and_kosher(): void
    {
        self::assertSame(['dining' => ['halal', 'kosher', 'vegan']], $this->fromUrl('dining[]=vegan&dining[]=vegetarian&dining[]=kosher&dining[]=halal')->toQuery());
    }

    public function test_removed_parameters_and_codes_are_dropped_silently(): void
    {
        $criteria = $this->fromUrl(
            'infra[]=wifi&furniture[]=chairs&tech[]=projector_screen&rooms=3&area=100&height=3'
            .'&access[]=airport&access[]=highway&surroundings[]=spa_wellness&surroundings[]=playground'
            .'&ceremony[]=church_nearby&amenity[]=panorama',
        );

        self::assertSame([], $criteria->toQuery());
        self::assertEquals(SearchCriteria::none(), $criteria);
    }

    public function test_curfew_takes_only_the_scalar_none(): void
    {
        self::assertTrue($this->fromUrl('curfew=none')->noCurfew);
        foreach (['curfew[]=none', 'curfew=None', 'curfew=x', 'curfew=', 'curfew[a]=none'] as $url) {
            self::assertFalse($this->fromUrl($url)->noCurfew, $url);
            self::assertSame([], $this->fromUrl($url)->toQuery(), $url);
        }
        self::assertFalse(SearchCriteria::none()->noCurfew);
    }

    public function test_only_the_codes_of_filter_codes_filter(): void
    {
        $criteria = $this->fromUrl('amenity[]=tent&amenity[]=overnight&usage[]=multiple_weddings&usage[]=exclusive');

        self::assertSame(['amenity' => ['overnight'], 'usage' => ['exclusive']], $criteria->toQuery());
    }

    public function test_offers_narrows_only_the_groups_of_filter_codes(): void
    {
        self::assertTrue(SearchCriteria::offers(TermGroup::Amenity, 'overnight'));
        self::assertFalse(SearchCriteria::offers(TermGroup::Amenity, 'tent'));
        self::assertTrue(SearchCriteria::offers(TermGroup::Usage, 'exclusive'));
        self::assertFalse(SearchCriteria::offers(TermGroup::Usage, 'multiple_weddings'));
        self::assertTrue(SearchCriteria::offers(TermGroup::Ceremony, 'chapel'));
        self::assertTrue(SearchCriteria::offers(TermGroup::Setting, 'anything'));
    }

    public function test_the_query_bag_round_trip_without_a_url(): void
    {
        $criteria = $this->fromUrl('place=8712&radius=0&setting=lake&menu=100&party=1');

        /** @var InputBag<string> $bag the shape Request::$query has */
        $bag = new InputBag($criteria->toQuery());

        self::assertEquals($criteria, SearchCriteria::fromQuery($bag, $this->known));
    }

    public function test_permuted_and_duplicated_input_gives_one_canonical_query(): void
    {
        $a = $this->fromUrl('setting[]=lake&setting[]=countryside&setting[]=lake&access[]=station&dining[]=vegan&dining[]=halal&canton=ZH');
        $b = $this->fromUrl('dining[]=halal&canton=zh&setting[]=countryside&access[]=station&access[]=station&setting[]=lake&dining[]=vegan&dining[]=vegan');

        self::assertSame($a->toQuery(), $b->toQuery());
        self::assertSame(['canton' => 'zh', 'setting' => ['countryside', 'lake'], 'access' => ['station'], 'dining' => ['halal', 'vegan']], $a->toQuery());
    }

    public function test_defaults(): void
    {
        self::assertSame([], SearchCriteria::none()->toQuery());
        self::assertSame(1, SearchCriteria::none()->page);
        self::assertSame([], $this->fromUrl('')->toQuery());

        $withoutRadius = $this->fromUrl('place='.self::TOWN);
        self::assertSame(5, $withoutRadius->radius);
        self::assertSame(['place' => self::TOWN], $withoutRadius->toQuery());

        $zero = $this->fromUrl('place=8712&radius=0');
        self::assertSame(0, $zero->radius);
        self::assertSame(['place' => '8712', 'radius' => '0'], $zero->toQuery());
        self::assertTrue($zero->isZipPlace());

        $radiusAlone = $this->fromUrl('radius=10');
        self::assertNull($radiusAlone->place);
        self::assertNull($radiusAlone->radius);
        self::assertSame([], $radiusAlone->toQuery());
    }

    public function test_a_town_uuid_is_lower_cased(): void
    {
        $criteria = $this->fromUrl('place='.strtoupper(self::TOWN));

        self::assertSame(self::TOWN, $criteria->place);
        self::assertFalse($criteria->isZipPlace());
    }

    #[DataProvider('garbage')]
    public function test_garbage_is_dropped_silently(string $url): void
    {
        self::assertSame([], $this->fromUrl($url)->toQuery());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function garbage(): iterable
    {
        foreach (['abc', '0', '50001', '-5', '1e3', '', '123456'] as $guests) {
            yield 'guests='.$guests => ['guests='.$guests];
        }
        yield 'guests[]' => ['guests[]=5'];
        yield 'canton=xx' => ['canton=xx'];
        yield 'canton[]' => ['canton[]=zh'];
        foreach (['foo', '123', '12345', '0198a3c4-6b1e-7f3a-9c2d'] as $place) {
            yield 'place='.$place => ['place='.$place.'&radius=10'];
        }
        yield 'place[]' => ['place[]=8712'];
        foreach (['', 'Zuerich', 'z%C3%BCrich', '-zuerich', 'zuerich-', 'am--rhein', 'am_rhein', 'am%20rhein', 'zuerich%0A', str_repeat('a', 65)] as $region) {
            yield 'region='.$region => ['region='.$region];
        }
        yield 'region[]' => ['region[]=Zuerich'];
        yield 'region nested' => ['region[][]=zuerich'];
        foreach (['', '0', '5001', '-5', 'abc', '80.5', '1e3', '50000'] as $capacity) {
            yield 'capacity_min='.$capacity => ['capacity_min='.$capacity];
        }
        yield 'capacity_min[]' => ['capacity_min[]=80'];
        yield 'q empty' => ['q='];
        yield 'q punctuation' => ['q=%25%25%25'];
        yield 'q blank' => ['q=%20%20'];
        yield 'q invalid UTF-8' => ['q=%C3%28'];
        yield 'q[]' => ['q[]=x'];
        yield 'setting unknown' => ['setting=unknown'];
        yield 'setting nested' => ['setting[][]=lake'];
        yield 'surroundings with a setting code' => ['surroundings=lake'];
        yield 'surroundings outside FILTER_CODES' => ['surroundings[]=spa_wellness'];
        yield 'ceremony outside FILTER_CODES' => ['ceremony[]=church_nearby'];
        yield 'amenity panorama' => ['amenity[]=panorama'];
        yield 'dining outside FILTER_CODES' => ['dining[]=vegetarian'];
        yield 'access airport' => ['access[]=airport'];
        yield 'suitable_for is no filter' => ['suitable_for[]=wedding'];
        yield 'access moon' => ['access[]=moon'];
        yield 'access upper case' => ['access[]=STATION'];
        yield 'ceremony unknown' => ['ceremony[]=nope'];
        yield 'amenity unknown' => ['amenity[]=nope'];
        yield 'amenity outside FILTER_CODES' => ['amenity[]=tent'];
        yield 'usage outside FILTER_CODES' => ['usage[]=multiple_weddings'];
        yield 'price unknown' => ['price[]=cheap'];
        yield 'price upper case' => ['price[]=MODERATE'];
        yield 'price nested' => ['price[][]=moderate'];
        yield 'curfew unknown' => ['curfew=late'];
        yield 'rooms (removed)' => ['rooms=2'];
        yield 'area (removed)' => ['area=100'];
        yield 'height (removed)' => ['height=3.5'];
        yield 'infra (removed)' => ['infra[]=wifi'];
        yield 'party=yes' => ['party=yes'];
        yield 'kids=true' => ['kids=true'];
        foreach (['0', '1001', '1.5', 'abc'] as $menu) {
            yield 'menu='.$menu => ['menu='.$menu];
        }
        foreach (['0', 'abc', '1001', '1', '-2', '2.5'] as $page) {
            yield 'page='.$page => ['page='.$page];
        }
        yield 'page[]' => ['page[]=2'];
    }

    /**
     * @return iterable<string, array{string, GuestBand, string}>
     */
    public static function legacyGuests(): iterable
    {
        foreach ([
            '120' => GuestBand::UpTo150, '80' => GuestBand::UpTo100, '1' => GuestBand::UpTo50, '50' => GuestBand::UpTo50,
            '51' => GuestBand::UpTo100, '150' => GuestBand::UpTo150, '151' => GuestBand::Over150, '200' => GuestBand::Over150,
            '500' => GuestBand::Over150, '50000' => GuestBand::Over150,
        ] as $guests => $band) {
            yield 'guests='.$guests => [(string) $guests, $band, (string) $band->value];
        }
    }

    #[DataProvider('legacyGuests')]
    public function test_a_legacy_guest_count_maps_to_its_band(string $guests, GuestBand $band, string $canonical): void
    {
        $criteria = $this->fromUrl('guests='.$guests);

        self::assertSame($band, $criteria->guests);
        self::assertSame($canonical, $criteria->toQuery()['guests'] ?? null);
    }

    public function test_garbage_next_to_valid_values_keeps_the_valid_ones(): void
    {
        $criteria = $this->fromUrl('guests=abc&canton=zh&setting[]=nope&setting[]=lake&page[]=x&radius=999&q[]=1&menu[]=2');

        self::assertSame(['canton' => 'zh', 'setting' => ['lake']], $criteria->toQuery());
    }

    public function test_out_of_range_radius_falls_back_to_the_default(): void
    {
        foreach (['51', '-1', 'abc', ''] as $radius) {
            self::assertSame(5, $this->fromUrl('place=8712&radius='.$radius)->radius, $radius);
        }
        self::assertSame(50, $this->fromUrl('place=8712&radius=50')->radius);
    }

    public function test_a_scalar_term_is_a_one_element_list(): void
    {
        self::assertSame(['lake'], $this->fromUrl('setting=lake')->termCodes(TermGroup::Setting));
        self::assertSame(['setting' => ['lake']], $this->fromUrl('setting=lake')->toQuery());
    }

    public function test_q_is_normalised(): void
    {
        self::assertSame('Gasthof Müller', $this->fromUrl('q=%20%20Gasthof%20%0A%09M%C3%BCller%20')->q);
        self::assertSame(str_repeat('a', 100), $this->fromUrl('q='.str_repeat('a', 150))->q);
        self::assertSame('日本', $this->fromUrl('q=%E6%97%A5%E6%9C%AC')->q);
    }

    public function test_with_page_is_clamped(): void
    {
        self::assertSame(1, SearchCriteria::none()->withPage(0)->page);
        self::assertSame(1000, SearchCriteria::none()->withPage(5000)->page);
        self::assertSame(['page' => '7'], SearchCriteria::none()->withPage(7)->toQuery());
    }

    public function test_with_canton_keeps_the_other_filters(): void
    {
        $criteria = $this->fromUrl('guests=100&setting[]=lake&page=2')->withCanton(Canton::ZH);

        self::assertSame(['canton' => 'zh', 'guests' => '100', 'setting' => ['lake'], 'page' => '2'], $criteria->toQuery());
        self::assertNull($criteria->withCanton(null)->canton);
    }

    private function fromUrl(string $queryString): SearchCriteria
    {
        parse_str($queryString, $parameters);
        /** @var array<string, mixed> $parameters */
        /** @var InputBag<string> $bag the shape Request::$query has */
        $bag = new InputBag($parameters);

        return SearchCriteria::fromQuery($bag, $this->known);
    }
}
