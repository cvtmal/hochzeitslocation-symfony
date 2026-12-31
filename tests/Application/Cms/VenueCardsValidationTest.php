<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueKind;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\FormField;
use Zenstruck\Foundry\Test\Factories;

/**
 * Every venue CHECK a card can reach, and the length limits of D17, refused by the form before the database
 * sees it: 422, the field marked invalid, nothing stored. One success row per card proves the value lands.
 */
final class VenueCardsValidationTest extends WebTestCase
{
    use AdminSession;
    use Factories;
    use ImportsTownDataset;

    /**
     * @return iterable<string, array{string, array<string, string>, string}> form name, values, selector of the marked field
     */
    public static function refused(): iterable
    {
        $long = static fn (int $length): string => str_repeat('a', $length);

        yield 'capacity max 0' => ['venue_basics', ['capacityMax' => '0'], '#venue_basics_capacityMax'];
        yield 'capacity max 50001' => ['venue_basics', ['capacityMax' => '50001'], '#venue_basics_capacityMax'];
        yield 'capacity min 0' => ['venue_basics', ['capacityMin' => '0'], '#venue_basics_capacityMin'];
        yield 'capacity min above max' => ['venue_basics', ['capacityMin' => '400'], '#venue_basics_capacityMax'];
        yield 'ideal range 100 to 90 (#90)' => ['venue_basics', ['capacityIdealMin' => '100', 'capacityIdealMax' => '90'], '#venue_basics_capacityIdealMax'];
        yield 'ideal range above the maximum' => ['venue_basics', ['capacityIdealMin' => '60', 'capacityIdealMax' => '400'], '#venue_basics_capacityIdealMax'];
        yield 'ideal range below the minimum of 50' => ['venue_basics', ['capacityIdealMin' => '10', 'capacityIdealMax' => '90'], '#venue_basics_capacityIdealMin'];
        yield 'ideal range without an end' => ['venue_basics', ['capacityIdealMin' => '60'], '#venue_basics_capacityIdealMax'];
        yield 'ideal range from 0' => ['venue_basics', ['capacityIdealMin' => '0', 'capacityIdealMax' => '90'], '#venue_basics_capacityIdealMin'];
        yield 'name too long' => ['venue_basics', ['name' => $long(151)], '#venue_basics_name'];
        yield 'slug with capitals' => ['venue_basics', ['slug' => 'Schloss-Seeblick'], '#venue_basics_slug'];
        yield 'slug too long' => ['venue_basics', ['slug' => $long(161)], '#venue_basics_slug'];

        yield 'summary above 160 characters (#83)' => ['venue_texts', ['texts][de][summary' => $long(161)], '#venue_texts_texts_de_summary'];
        yield 'meta description too long' => ['venue_texts', ['texts][de][metaDescription' => $long(161)], '#venue_texts_texts_de_metaDescription'];
        yield 'parking text too long' => ['venue_texts', ['texts][de][parkingText' => $long(251)], '#venue_texts_texts_de_parkingText'];

        yield 'town without a ZIP' => ['venue_address', ['town' => 'Meilen'], '#venue_address_town'];
        yield 'five-digit ZIP' => ['venue_address', ['town' => '87061 Meilen'], '#venue_address_town'];
        yield 'street without a town' => ['venue_address', ['town' => ''], '#venue_address_street'];
        yield 'street too long' => ['venue_address', ['street' => $long(151)], '#venue_address_street'];
        yield 'latitude outside Switzerland' => ['venue_address', ['lat' => '48.5'], '#venue_address_lat'];
        yield 'longitude outside Switzerland' => ['venue_address', ['lng' => '11.2'], '#venue_address_lng'];
        yield 'latitude alone' => ['venue_address', ['lng' => ''], '#venue_address_lng'];
        yield 'latitude not a number' => ['venue_address', ['lat' => '47,3x'], '#venue_address_lat'];
        yield 'distance above 500 km' => ['venue_address', ['stationKm' => '501'], '#venue_address_stationKm'];
        yield 'distance with two decimals' => ['venue_address', ['highwayKm' => '3.25'], '#venue_address_highwayKm'];
        yield 'distance name without km' => ['venue_address', ['stationKm' => ''], '#venue_address_stationKm'];
        yield 'distance name too long' => ['venue_address', ['airportName' => $long(151)], '#venue_address_airportName'];

        yield 'no Haupt-Art' => ['venue_terms', ['mainKind' => ''], '#venue_terms_mainKind'];
        yield 'unknown Haupt-Art' => ['venue_terms', ['mainKind' => 'palace'], '#venue_terms_mainKind'];

        yield 'free kind too long (#96)' => ['venue_terms', ['mainKind' => 'special', 'texts][de][customKind' => $long(61)], '#venue_terms_texts_de_customKind'];
        yield 'free kind with another Haupt-Art' => ['venue_terms', ['mainKind' => 'castle', 'texts][de][customKind' => 'Zirkuszelt'], '#venue_terms_texts_de_customKind'];

        yield 'standing capacity 50001' => ['venue_wedding', ['capacityStanding' => '50001'], '#venue_wedding_capacityStanding'];
        yield 'unknown party rule' => ['venue_wedding', ['party' => 'always'], '#venue_wedding_party_error'];
        yield 'curfew time without a curfew' => ['venue_wedding', ['hasCurfew' => 'no'], '#venue_wedding_curfewAt'];
        yield 'ambience too long' => ['venue_wedding', ['texts][de][ambience' => $long(61)], '#venue_wedding_texts_de_ambience'];
        yield 'party note too long' => ['venue_wedding', ['texts][de][partyNote' => $long(251)], '#venue_wedding_texts_de_partyNote'];
        yield 'further languages too long (#96)' => ['venue_wedding', ['texts][de][languagesOther' => $long(121)], '#venue_wedding_texts_de_languagesOther'];
        yield 'unknown catering' => ['venue_wedding', ['catering' => 'sometimes'], '#venue_wedding_catering'];
        yield 'corkage with centimes' => ['venue_wedding', ['corkageChf' => '15.50'], '#venue_wedding_corkageChf'];
        yield 'corkage above CHF 10\'000\'000' => ['venue_wedding', ['corkageChf' => '10000001'], '#venue_wedding_corkageChf'];
        yield 'overnight rooms 0' => ['venue_wedding', ['overnightRooms' => '0'], '#venue_wedding_overnightRooms'];
        yield 'parking spaces 100001' => ['venue_wedding', ['parkingSpaces' => '100001'], '#venue_wedding_parkingSpaces'];
        yield 'free parking without parking (#83 P-8)' => ['venue_wedding', ['parkingFree' => 'yes'], '#venue_wedding_parkingFree_error'];
        yield 'unknown usage' => ['venue_wedding', ['usage' => 'party'], '#venue_wedding_usage_error'];
        yield 'curfew extendable without a curfew' => ['venue_wedding', ['hasCurfew' => 'no', 'curfewAt' => '', 'curfewExtendable' => 'yes'], '#venue_wedding_curfewExtendable_error'];
        yield 'hotel above 500 km' => ['venue_wedding', ['hotelNearbyKm' => '501'], '#venue_wedding_hotelNearbyKm'];
        yield 'hotel with two decimals' => ['venue_wedding', ['hotelNearbyKm' => '1.25'], '#venue_wedding_hotelNearbyKm'];

        yield 'phone of letters' => ['venue_contact', ['phone' => 'abc'], '#venue_contact_phone'];
        yield 'e-mail without a dot in the domain' => ['venue_contact', ['inquiryEmail' => 'info@seeblick'], '#venue_contact_inquiryEmail'];
        yield 'website without http' => ['venue_contact', ['website' => 'ftp://seeblick.example'], '#venue_contact_website'];
        yield 'instagram naming a website' => ['venue_contact', ['instagram' => 'https://www.seeblick.example'], '#venue_contact_instagram'];
        yield 'instagram post, not a profile' => ['venue_contact', ['instagram' => 'https://www.instagram.com/p/C0abc123/'], '#venue_contact_instagram'];
        yield 'instagram handle with a space' => ['venue_contact', ['instagram' => '@schloss seeblick'], '#venue_contact_instagram'];
        yield 'instagram handle of 31 characters' => ['venue_contact', ['instagram' => str_repeat('a', 31)], '#venue_contact_instagram'];
        yield 'unknown salutation (#96)' => ['venue_contact', ['salutation' => 'dr'], '#venue_contact_salutation'];
        yield 'contact person too long' => ['venue_contact', ['contactPerson' => $long(151)], '#venue_contact_contactPerson'];

        yield 'unknown package' => ['venue_package', ['package' => 'gold'], '#venue_package_package'];
        yield 'unknown award' => ['venue_package', ['award' => 'best'], '#venue_package_award'];

        yield 'unknown price level' => ['venue_prices', ['priceLevel' => 'cheap'], '#venue_prices_priceLevel_error'];
        yield 'menu price -1' => ['venue_prices', ['menuFrom' => '-1'], '#venue_prices_menuFrom'];
        yield 'menu price above CHF 10\'000' => ['venue_prices', ['menuFrom' => '10001'], '#venue_prices_menuFrom'];
        yield 'room rent with decimals' => ['venue_prices', ['roomRentFrom' => '1500.50'], '#venue_prices_roomRentFrom'];
        yield 'minimum spend above CHF 10\'000\'000' => ['venue_prices', ['minimumSpend' => '10000001'], '#venue_prices_minimumSpend'];
        yield 'caterer fee above CHF 10\'000\'000' => ['venue_prices', ['externalCatererFee' => '10000001'], '#venue_prices_externalCatererFee'];
        yield 'caterer fee with decimals' => ['venue_prices', ['externalCatererFee' => '400.50'], '#venue_prices_externalCatererFee'];

        yield 'legal name too long' => ['venue_billing', ['legalName' => $long(151)], '#venue_billing_legalName'];
        yield 'billing address too long' => ['venue_billing', ['billingAddress' => $long(501)], '#venue_billing_billingAddress'];

        yield 'offer text too long' => ['venue_offer', ['offerTexts][de' => $long(161)], '#venue_offer_offerTexts_de'];
        yield 'offer day not a date' => ['venue_offer', ['offerFrom' => '31.03.2027'], '#venue_offer_offerFrom'];
        yield 'offer day that does not exist' => ['venue_offer', ['offerUntil' => '2027-02-30'], '#venue_offer_offerUntil'];
        yield 'offer ending before it starts' => ['venue_offer', ['offerFrom' => '2027-03-01', 'offerUntil' => '2027-02-28'], '#venue_offer_offerUntil'];

        yield 'package price abc' => ['venue_wedding_packages', ['rows][0][title' => 'Ganztag', 'rows][0][price' => 'abc', 'rows][0][priceUnit' => 'flat'], '#venue_wedding_packages_rows_0_price'];
        yield 'package per guest above CHF 10\'000' => ['venue_wedding_packages', ['rows][0][title' => 'Ganztag', 'rows][0][price' => '10001', 'rows][0][priceUnit' => 'per_guest'], '#venue_wedding_packages_rows_0_price'];
        yield 'package title too long' => ['venue_wedding_packages', ['rows][0][title' => $long(121), 'rows][0][price' => '100', 'rows][0][priceUnit' => 'flat'], '#venue_wedding_packages_rows_0_title'];
        yield 'package minimum guests 0' => ['venue_wedding_packages', ['rows][0][title' => 'Ganztag', 'rows][0][price' => '100', 'rows][0][priceUnit' => 'flat', 'rows][0][minGuests' => '0'], '#venue_wedding_packages_rows_0_minGuests'];
        yield 'package position 0' => ['venue_wedding_packages', ['rows][0][title' => 'Ganztag', 'rows][0][price' => '100', 'rows][0][priceUnit' => 'flat', 'rows][0][position' => '0'], '#venue_wedding_packages_rows_0_position'];

        yield 'unknown partner category' => ['venue_partners', ['rows][0][category' => 'baker', 'rows][0][name' => 'Bäckerei'], '#venue_partners_rows_0_category'];
        yield 'partner name too long' => ['venue_partners', ['rows][0][category' => 'dj', 'rows][0][name' => $long(121)], '#venue_partners_rows_0_name'];

        yield 'video over ftp' => ['venue_story', ['videoUrl' => 'ftp://vimeo.com/123'], '#venue_story_videoUrl'];
        yield 'answer too long' => ['venue_story', ['answers][de][answerUnique' => $long(501)], '#venue_story_answers_de_answerUnique'];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('refused')]
    public function test_a_value_the_database_would_refuse_is_a_field_error(string $formName, array $values, string $selector): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();
        $before = $this->snapshot($venue);

        $crawler = $this->post($venue, $formName, $values);

        self::assertResponseStatusCodeSame(422);
        $marked = $crawler->filter($selector);
        self::assertCount(1, $marked, $selector);
        if (!str_ends_with($selector, '_error')) {
            self::assertSame('true', $marked->attr('aria-invalid'), $selector);
        }
        self::assertSame($before, $this->snapshot($venue));
    }

    /**
     * @return iterable<string, array{string, array<string, string>, string, string, string}> form name, values, SQL of the stored value, expected, field shown
     */
    public static function stored(): iterable
    {
        yield 'basics' => ['venue_basics', ['capacityMax' => '350'], 'SELECT capacity_max::text FROM venues WHERE id = ?', '350', '#venue_basics_capacityMax'];
        yield 'texts' => ['venue_texts', ['texts][de][summary' => 'Ein Schloss am Zürichsee.'], "SELECT summary FROM venue_translations WHERE venue_id = ? AND locale = 'de'", 'Ein Schloss am Zürichsee.', '#venue_texts_texts_de_summary'];
        yield 'address' => ['venue_address', ['stationKm' => '1,4'], 'SELECT distance_station_km::text FROM venues WHERE id = ?', '1.4', '#venue_address_stationKm'];
        yield 'terms' => ['venue_terms', ['mainKind' => 'winery'], 'SELECT main_kind FROM venues WHERE id = ?', 'winery', '#venue_terms_mainKind'];
        yield 'wedding' => ['venue_wedding', ['overnightRooms' => '12'], 'SELECT overnight_rooms::text FROM venues WHERE id = ?', '12', '#venue_wedding_overnightRooms'];
        yield 'corkage' => ['venue_wedding', ['corkageChf' => '15'], 'SELECT corkage_rappen::text FROM venues WHERE id = ?', '1500', '#venue_wedding_corkageChf'];
        yield 'parking spaces' => ['venue_wedding', ['parkingSpaces' => '40'], 'SELECT parking_spaces::text FROM venues WHERE id = ?', '40', '#venue_wedding_parkingSpaces'];
        yield 'catering' => ['venue_wedding', ['catering' => 'fixed_partner'], 'SELECT catering FROM venues WHERE id = ?', 'fixed_partner', '#venue_wedding_catering'];
        yield 'usage' => ['venue_wedding', ['usage' => 'exclusive'], "SELECT string_agg(term_code, ',') FROM venue_terms WHERE venue_id = ? AND term_group = 'usage'", 'exclusive', 'input[name="venue_wedding[usage]"][value="exclusive"]'];
        yield 'contact' => ['venue_contact', ['website' => 'https://neu.seeblick.example'], 'SELECT website FROM venues WHERE id = ?', 'https://neu.seeblick.example', '#venue_contact_website'];
        yield 'salutation (#96)' => ['venue_contact', ['salutation' => 'mr'], 'SELECT contact_salutation FROM venues WHERE id = ?', 'mr', '#venue_contact_salutation'];
        yield 'free kind (#96)' => ['venue_terms', ['texts][de][customKind' => 'Zirkuszelt', 'mainKind' => 'special'], "SELECT custom_kind FROM venue_translations WHERE venue_id = ? AND locale = 'de'", 'Zirkuszelt', '#venue_terms_texts_de_customKind'];
        yield 'further languages (#96)' => ['venue_wedding', ['texts][de][languagesOther' => 'Portugiesisch'], "SELECT languages_other FROM venue_translations WHERE venue_id = ? AND locale = 'de'", 'Portugiesisch', '#venue_wedding_texts_de_languagesOther'];
        yield 'prices' => ['venue_prices', ['menuFrom' => '150'], 'SELECT menu_from_rappen::text FROM venues WHERE id = ?', '15000', '#venue_prices_menuFrom'];
        yield 'wedding packages' => ['venue_wedding_packages', ['rows][0][title' => 'Ganztag', 'rows][0][price' => '185', 'rows][0][priceUnit' => 'per_guest'], 'SELECT title FROM venue_wedding_packages WHERE venue_id = ?', 'Ganztag', '#venue_wedding_packages_rows_0_title'];
        yield 'story' => ['venue_story', ['videoUrl' => 'https://vimeo.com/123'], 'SELECT video_url FROM venues WHERE id = ?', 'https://vimeo.com/123', '#venue_story_videoUrl'];
        yield 'partners' => ['venue_partners', ['rows][0][name' => 'DJ Beat', 'rows][0][category' => 'dj'], 'SELECT name FROM venue_partners WHERE venue_id = ?', 'DJ Beat', '#venue_partners_rows_0_name'];
        yield 'furniture partner (#90)' => ['venue_partners', ['rows][0][category' => 'furniture', 'rows][0][name' => 'Tisch und Stuhl'], 'SELECT category FROM venue_partners WHERE venue_id = ?', 'furniture', '#venue_partners_rows_0_category'];
        yield 'hotel nearby' => ['venue_wedding', ['hotelNearbyKm' => '3.5'], 'SELECT hotel_nearby_km::text FROM venues WHERE id = ?', '3.5', '#venue_wedding_hotelNearbyKm'];
        yield 'billing' => ['venue_billing', ['legalName' => 'Seeblick Gastro AG'], 'SELECT legal_name FROM venues WHERE id = ?', 'Seeblick Gastro AG', '#venue_billing_legalName'];
        yield 'billing address' => ['venue_billing', ['billingAddress' => 'Postfach 12, 8001 Zürich'], 'SELECT billing_address FROM venues WHERE id = ?', 'Postfach 12, 8001 Zürich', '#venue_billing_billingAddress'];
        yield 'offer' => ['venue_offer', ['offerUntil' => '2030-03-31'], 'SELECT offer_until::text FROM venues WHERE id = ?', '2030-03-31', '#venue_offer_offerUntil'];
        yield 'offer text' => ['venue_offer', ['offerTexts][de' => 'Nov.–März −20 %'], "SELECT offer_text FROM venue_translations WHERE venue_id = ? AND locale = 'de'", 'Nov.–März −20 %', '#venue_offer_offerTexts_de'];
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('stored')]
    public function test_a_valid_value_is_stored_and_shown(string $formName, array $values, string $sql, string $expected, string $selector): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();

        $this->post($venue, $formName, $values);

        self::assertResponseRedirects();
        self::assertSame($expected, $this->connection->fetchOne($sql, [$venue->id()]));
        $crawler = $this->client->followRedirect();
        $field = $crawler->filter($selector);
        self::assertCount(1, $field, $selector);
        $shown = match ($field->nodeName()) {
            'textarea' => $field->text(),
            'select' => $field->filter('option[selected]')->count() > 0 ? (string) $field->filter('option[selected]')->attr('value') : '',
            default => 'radio' === $field->attr('type') ? (string) $field->attr('checked') : (string) $field->attr('value'),
        };
        self::assertSame(match ($formName) {
            'venue_address' => '1.4',
            'venue_wedding' => 'usage' === array_key_first($values) ? 'checked' : array_values($values)[0],
            default => array_values($values)[0],
        }, $shown);
    }

    public function test_minimum_ideal_range_and_maximum_are_stored_and_shown(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();
        $numbers = ['capacityMin' => '30', 'capacityIdealMin' => '60', 'capacityIdealMax' => '90', 'capacityMax' => '150'];

        $this->post($venue, 'venue_basics', $numbers);

        self::assertResponseRedirects();
        self::assertSame([30, 60, 90, 150], $this->connection->fetchNumeric('SELECT capacity_min, capacity_ideal_min, capacity_ideal_max, capacity_max FROM venues WHERE id = ?', [$venue->id()]));
        $crawler = $this->client->followRedirect();
        foreach ($numbers as $field => $value) {
            self::assertSame($value, $crawler->filter('#venue_basics_'.$field)->attr('value'), $field);
        }
    }

    /** #90: the eight new food options and «Eigene Küche» are chips like the others. */
    public function test_the_new_food_options_and_the_own_kitchen_are_stored_and_shown(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();

        foreach ([
            ['venue_wedding', 'dining', ['diabetic', 'flying_dinner', 'lactose_free', 'midnight_snack', 'next_day_brunch', 'no_pork', 'organic', 'regional_seasonal']],
            ['venue_terms', 'infrastructure', ['own_kitchen']],
        ] as [$formName, $group, $codes]) {
            $form = $this->client->request('GET', '/admin/locations/'.$venue->number())->filter('form[name="'.$formName.'"]')->form();
            $shown = $form->getPhpValues()[$formName];
            \assert(\is_array($shown));
            $this->client->request('POST', $form->getUri(), [$formName => [$group => $codes] + $shown]);

            self::assertResponseRedirects();
            self::assertSame($codes, $this->connection->fetchFirstColumn('SELECT term_code FROM venue_terms WHERE venue_id = ? AND term_group = ? ORDER BY term_code', [$venue->id(), $group]));
            $crawler = $this->client->followRedirect();
            foreach ($codes as $code) {
                self::assertSame('checked', $crawler->filter('input[name="'.$formName.'['.$group.'][]"][value="'.$code.'"]')->attr('checked'), $code);
            }
        }
    }

    /**
     * #83 (P-8): a number ticks its Ausstattung chip, and «Parkplätze gratis» is kept once spaces tick parking. The chips
     * the form sent stay as they were (no corkage, overnight or parking among them).
     */
    public function test_a_number_ticks_its_amenity_and_free_parking_rides_on_the_spaces(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();

        $this->post($venue, 'venue_wedding', ['corkageChf' => '0', 'overnightRooms' => '8', 'parkingSpaces' => '25', 'parkingFree' => 'yes']);

        self::assertResponseRedirects();
        self::assertSame(
            ['corkage', 'dance_floor', 'overnight', 'parking'],
            $this->connection->fetchFirstColumn("SELECT term_code FROM venue_terms WHERE venue_id = ? AND term_group = 'amenity' ORDER BY term_code", [$venue->id()]),
        );
        self::assertSame(
            ['corkage_rappen' => 0, 'overnight_rooms' => 8, 'parking_spaces' => 25, 'parking_free' => true],
            $this->connection->fetchAssociative('SELECT corkage_rappen, overnight_rooms, parking_spaces, parking_free FROM venues WHERE id = ?', [$venue->id()]),
        );
        $crawler = $this->client->followRedirect();
        self::assertSame('checked', $crawler->filter('#venue_wedding_parkingFree_0')->attr('checked'));
        self::assertSame('checked', $crawler->filter('input[name="venue_wedding[amenity][]"][value="parking"]')->attr('checked'));
    }

    /** #83: the free-parking refusal names its field in German and changes nothing. */
    public function test_free_parking_without_parking_is_refused_at_its_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();
        $before = $this->snapshot($venue);

        $crawler = $this->post($venue, 'venue_wedding', ['parkingFree' => 'yes']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Parkplätze', $crawler->filter('#venue_wedding_parkingFree_error')->text());
        self::assertSame($before, $this->snapshot($venue));
    }

    /** #59: Haupt-Art, weitere Arten, Lage with its main setting, Stil and Apéro-Location are one save of the card "Merkmale". */
    public function test_the_terms_card_stores_all_five_fields_and_shows_them(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();

        $this->postTerms($venue, [
            'mainKind' => 'castle',
            'kind' => ['hotel', 'villa', 'winery'],
            'setting' => ['lake', 'forest'],
            'mainSetting' => 'forest',
            'style' => ['romantic', 'historic'],
            'aperoLocation' => '1',
        ]);

        self::assertResponseRedirects();
        self::assertSame(['castle', true], $this->connection->fetchNumeric('SELECT main_kind, apero_location FROM venues WHERE id = ?', [$venue->id()]));
        self::assertSame(
            ['kind' => 'hotel,villa,winery', 'setting' => 'forest*,lake', 'style' => 'historic,romantic'],
            $this->connection->fetchAllKeyValue(
                "SELECT term_group, string_agg(term_code || CASE WHEN is_main THEN '*' ELSE '' END, ',' ORDER BY term_code) FROM venue_terms WHERE venue_id = ? AND term_group IN ('kind', 'setting', 'style') GROUP BY term_group ORDER BY term_group",
                [$venue->id()],
            ),
        );

        $card = $this->client->followRedirect()->filter('form[name="venue_terms"]');
        self::assertSame('castle', $card->filter('#venue_terms_mainKind option[selected]')->attr('value'));
        // The chips stand in the vocabulary's order.
        self::assertSame(['hotel', 'winery', 'villa'], $card->filter('input[name="venue_terms[kind][]"][checked]')->extract(['value']));
        self::assertSame(['romantic', 'historic'], $card->filter('input[name="venue_terms[style][]"][checked]')->extract(['value']));
        self::assertSame('forest', $card->filter('#venue_terms_mainSetting option[selected]')->attr('value'));
        self::assertCount(1, $card->filter('#venue_terms_aperoLocation[checked]'));
        // No expander of #59's old "more" chips; the long groups fold away as their own fields since #86 (P-9).
        self::assertCount(0, $card->filter('details:not(.field--collapsible), [name^="venue_terms[building]"], [name="venue_terms[mainBuilding]"]'));
        self::assertCount(2, $card->filter('details.field--collapsible'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function refusedKinds(): iterable
    {
        yield 'four weitere Arten' => [['mainKind' => 'castle', 'kind' => ['hall', 'hotel', 'villa', 'winery']]];
        yield 'the Haupt-Art among the weitere Arten' => [['mainKind' => 'castle', 'kind' => ['castle', 'villa']]];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('refusedKinds')]
    public function test_the_terms_card_refuses_what_breaks_a_kind_rule(array $values): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();
        $before = $this->snapshot($venue);

        $crawler = $this->postTerms($venue, $values);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('#venue_terms_kind_error'));
        self::assertCount(1, $crawler->filter('.field__error'));
        self::assertSame($before, $this->snapshot($venue));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function instagramInputs(): iterable
    {
        yield 'handle' => ['remise.rebhalde'];
        yield '@handle' => ['@remise.rebhalde'];
        yield 'profile URL' => ['https://www.instagram.com/remise.rebhalde/?hl=de'];
        yield 'profile URL over http, without www' => ['http://instagram.com/remise.rebhalde'];
    }

    /** The card stores every accepted shape as the one profile link, and shows that link back (#45 F-m3). */
    #[DataProvider('instagramInputs')]
    public function test_an_instagram_handle_or_url_is_stored_as_the_profile_link(string $input): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();

        $this->post($venue, 'venue_contact', ['instagram' => $input]);

        self::assertResponseRedirects();
        self::assertSame('https://www.instagram.com/remise.rebhalde', $this->connection->fetchOne('SELECT instagram FROM venues WHERE id = ?', [$venue->id()]));
        $crawler = $this->client->followRedirect();
        self::assertSame('https://www.instagram.com/remise.rebhalde', $crawler->filter('#venue_contact_instagram')->attr('value'));
    }

    public function test_an_emptied_instagram_is_removed(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();

        $this->post($venue, 'venue_contact', ['instagram' => ' ']);

        self::assertResponseRedirects();
        self::assertNull($this->connection->fetchOne('SELECT instagram FROM venues WHERE id = ?', [$venue->id()]));
    }

    /**
     * The old `UrlType` stored a dotted handle typed without `@` as `https://remise.rebhalde`, which names no profile.
     * Sent back untouched it stays as stored and blocks no other field; a readable old shape shows as the profile link
     * (small-ux-followups F-M1).
     */
    public function test_an_untouched_unreadable_instagram_does_not_block_the_card(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();
        $this->connection->executeStatement("UPDATE venues SET instagram = 'https://remise.rebhalde' WHERE id = ?", [$venue->id()]);

        $this->post($venue, 'venue_contact', ['contactPerson' => 'Beat Muster']);

        self::assertResponseRedirects();
        self::assertSame(['Beat Muster', 'https://remise.rebhalde'], $this->connection->fetchNumeric('SELECT contact_person, instagram FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_a_readable_old_instagram_shows_as_the_profile_link(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = $this->venue();
        $this->connection->executeStatement("UPDATE venues SET instagram = 'https://@remiserebhalde' WHERE id = ?", [$venue->id()]);

        $crawler = $this->client->request('GET', '/admin/locations/'.$venue->number());

        self::assertSame('https://www.instagram.com/remiserebhalde', $crawler->filter('#venue_contact_instagram')->attr('value'));
    }

    private function venue(): Venue
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $venue = DetailVenues::full($em);
        // The card "Merkmale" asks for the Haupt-Art (#59), so the venue has one before a case changes it.
        $venue->changeMainKind(VenueKind::Hall);
        $em->flush();

        return $venue;
    }

    /**
     * Submits the card "Merkmale" with the given fields in place of what the editor shows; a chip group is the
     * list of its ticked codes.
     *
     * @param array<string, mixed> $values
     */
    private function postTerms(Venue $venue, array $values): Crawler
    {
        $form = $this->client->request('GET', '/admin/locations/'.$venue->number())->filter('form[name="venue_terms"]')->form();
        $shown = $form->getPhpValues()['venue_terms'];
        \assert(\is_array($shown));

        return $this->client->request('POST', $form->getUri(), ['venue_terms' => $values + $shown]);
    }

    /**
     * Opens the editor, changes the named fields of one card's form and submits it, as a browser would; values
     * the browser could not pick (an unknown choice) go through as typed.
     *
     * @param array<string, string> $values field paths below the form name, `texts][de][summary` for nested ones
     */
    private function post(Venue $venue, string $formName, array $values): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/locations/'.$venue->number());
        $form = $crawler->filter('form[name="'.$formName.'"]')->form();
        $form->disableValidation();
        foreach ($values as $path => $value) {
            $field = $form[$formName.'['.$path.']'];
            self::assertInstanceOf(FormField::class, $field);
            $field->setValue($value);
        }

        return $this->client->submit($form);
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Venue $venue): array
    {
        return [
            'venue' => $this->connection->fetchAssociative('SELECT * FROM venues WHERE id = ?', [$venue->id()]),
            'translations' => $this->connection->fetchAllAssociative('SELECT * FROM venue_translations WHERE venue_id = ? ORDER BY locale', [$venue->id()]),
            'terms' => $this->connection->fetchAllAssociative('SELECT * FROM venue_terms WHERE venue_id = ? ORDER BY term_group, term_code', [$venue->id()]),
            'wedding_packages' => $this->connection->fetchAllAssociative('SELECT * FROM venue_wedding_packages WHERE venue_id = ? ORDER BY position', [$venue->id()]),
            'partners' => $this->connection->fetchAllAssociative('SELECT * FROM venue_partners WHERE venue_id = ? ORDER BY position', [$venue->id()]),
            'audit' => $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]),
        ];
    }
}
