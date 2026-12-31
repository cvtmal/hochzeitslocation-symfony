<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The venue migration's constraints, proven against the real schema with raw SQL. Each
 * test seeds one town, two venues and one row in every child table inside a transaction
 * that is rolled back afterwards.
 *
 * test_every_constraint_has_a_rejection_case() lists every chk_/uk_/fk_ name of the 15
 * tables, so a new constraint without a case here fails.
 */
final class VenueSchemaMigrationTest extends KernelTestCase
{
    private const TABLES = [
        'venues', 'venue_translations', 'venue_slug_history', 'taxonomy_terms', 'venue_terms',
        'venue_rating_highlights', 'venue_reviews', 'rooms', 'room_translations', 'venue_documents',
        'venue_document_translations', 'venue_photos', 'venue_photo_translations',
        'venue_wedding_packages', 'venue_partners', 'venue_faq_entries',
    ];

    private const IDS = [
        '{town}' => '019a0000-0000-7000-8000-000000000001',
        '{venue}' => '019a0000-0000-7000-8000-000000000101',
        '{venue2}' => '019a0000-0000-7000-8000-000000000102',
        '{room}' => '019a0000-0000-7000-8000-000000000201',
        '{doc}' => '019a0000-0000-7000-8000-000000000301',
        '{photo}' => '019a0000-0000-7000-8000-000000000401',
        '{package}' => '019a0000-0000-7000-8000-000000000501',
        '{partner}' => '019a0000-0000-7000-8000-000000000601',
        '{faq}' => '019a0000-0000-7000-8000-000000000701',
        '{missing}' => '019a0000-0000-7000-8000-000000000999',
    ];

    /** The NOT NULL image variant columns of venue_photos (#5) with valid values. */
    private const PHOTO_COLUMNS = [
        '{photo-cols}' => 'width, height, dominant_color, variants',
        '{photo-vals}' => '1600, 1067, \'#b9a58c\', \'{"widths": [360, 640, 960, 1280], "formats": ["avif", "webp", "jpg"]}\'',
    ];

    private const SEED = [
        "INSERT INTO towns (id, canton_code, zip, name, slug, bfs_number, lat, lng, population) VALUES ('{town}', 'zh', '8999', 'Testdorf Venues', 'testdorf-venues', 9999, 47.3, 8.5, 100)",
        "INSERT INTO venues (id, name, status, capacity_max, zip, town_id, canton_code, lat, lng) VALUES ('{venue}', 'Testhaus', 'published', 100, '8999', '{town}', 'zh', 47.3, 8.5), ('{venue2}', 'Zweithaus', 'published', 50, '8999', '{town}', 'zh', 47.3, 8.5)",
        "INSERT INTO venue_translations (id, venue_id, locale, slug, summary) VALUES (gen_random_uuid(), '{venue}', 'de', 'testhaus-venues', 'Kurz.'), (gen_random_uuid(), '{venue2}', 'de', 'zweithaus-venues', 'Kurz.')",
        "INSERT INTO venue_slug_history (id, venue_id, locale, slug) VALUES (gen_random_uuid(), '{venue}', 'de', 'altes-testhaus')",
        "INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) VALUES ('{venue}', 'setting', 'lake', TRUE), ('{venue}', 'setting', 'city', FALSE), ('{venue}', 'kind', 'castle', FALSE)",
        "INSERT INTO venue_rating_highlights (venue_id, position, code) VALUES ('{venue}', 1, 'food')",
        "INSERT INTO venue_reviews (id, venue_id, locale, first_name, role, reviewed_month, text) VALUES (gen_random_uuid(), '{venue}', 'de', 'Anna', 'visitor_f', '2026-05-01', 'Schön.')",
        "INSERT INTO rooms (id, venue_id, position) VALUES ('{room}', '{venue}', 1)",
        "INSERT INTO room_translations (id, room_id, locale, name) VALUES (gen_random_uuid(), '{room}', 'de', 'Saal')",
        "INSERT INTO venue_documents (id, venue_id, position, path, size_bytes) VALUES ('{doc}', '{venue}', 1, 'demo/a.pdf', 1000)",
        "INSERT INTO venue_document_translations (id, venue_document_id, locale, title) VALUES (gen_random_uuid(), '{doc}', 'de', 'Preisliste')",
        // A venue photo and a room photo may share a position: the sequences are separate.
        "INSERT INTO venue_photos (id, venue_id, room_id, position, original_path, {photo-cols}) VALUES ('{photo}', '{venue}', NULL, 1, 'demo/a.jpg', {photo-vals}), (gen_random_uuid(), '{venue}', '{room}', 1, 'demo/b.jpg', {photo-vals})",
        "INSERT INTO venue_photo_translations (id, venue_photo_id, locale, alt) VALUES (gen_random_uuid(), '{photo}', 'de', 'Aussenansicht')",
        "INSERT INTO venue_wedding_packages (id, venue_id, position, title, price_rappen, price_unit) VALUES ('{package}', '{venue}', 1, 'Apéro', 9500, 'per_guest')",
        "INSERT INTO venue_partners (id, venue_id, position, category, name, website) VALUES ('{partner}', '{venue}', 1, 'photography', 'Foto Beispiel', 'https://example.ch')",
        "INSERT INTO venue_faq_entries (id, venue_id, position, question, answer) VALUES ('{faq}', '{venue}', 1, 'Gibt es Parkplätze?', 'Ja, vor dem Haus.')",
    ];

    private Connection $connection;

    protected function setUp(): void
    {
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        foreach (self::SEED as $sql) {
            $this->sql($sql);
        }
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    /**
     * Statements that must fail on the named constraint. Only the last statement of a case
     * is expected to fail; the optional third element replaces the constraint name as the
     * expected part of the error message.
     *
     * @return iterable<string, array{0: string, 1: list<string>, 2?: string}>
     */
    public static function rejections(): iterable
    {
        // venues
        // The NOT NULL of the generated package_rank (CASE without ELSE) fires before chk_venues_package;
        // either way an unknown package is rejected. VocabularyChecksTest pins the IN list.
        yield 'unknown package' => ['chk_venues_package', ["UPDATE venues SET package = 'gold' WHERE id = '{venue}'"], '"package_rank"'];
        yield 'Gratis granted (issue #23)' => ['chk_venues_package_granted', ["UPDATE venues SET package_granted = TRUE WHERE id = '{venue}'"]];
        yield 'a granted package back to Gratis with the flag left' => ['chk_venues_package_granted', [
            "UPDATE venues SET package = 'premium', package_granted = TRUE WHERE id = '{venue}'",
            "UPDATE venues SET package = 'free' WHERE id = '{venue}'",
        ]];
        yield 'unknown award' => ['chk_venues_award', ["UPDATE venues SET award = 'premium' WHERE id = '{venue}'"]];
        yield 'unknown status' => ['chk_venues_status', ["UPDATE venues SET status = 'draft' WHERE id = '{venue}'"]];
        yield 'unknown main kind' => ['chk_venues_main_kind', ["UPDATE venues SET main_kind = 'palace' WHERE id = '{venue}'"]];
        yield 'capacity above 50000' => ['chk_venues_capacity', ["UPDATE venues SET capacity_max = 50001 WHERE id = '{venue}'"]];
        yield 'capacity zero' => ['chk_venues_capacity', ["UPDATE venues SET capacity_max = 0 WHERE id = '{venue}'"]];
        yield 'capacity min above max' => ['chk_venues_capacity', ["UPDATE venues SET capacity_min = 101 WHERE id = '{venue}'"]];
        yield 'ideal range 100 to 90 (#90)' => ['chk_venues_capacity_ideal', ["UPDATE venues SET capacity_ideal_min = 100, capacity_ideal_max = 90 WHERE id = '{venue}'"]];
        yield 'ideal range above the maximum' => ['chk_venues_capacity_ideal', ["UPDATE venues SET capacity_ideal_min = 10, capacity_ideal_max = 200 WHERE id = '{venue}'"]];
        yield 'ideal range below the minimum' => ['chk_venues_capacity_ideal', ["UPDATE venues SET capacity_min = 30, capacity_ideal_min = 20, capacity_ideal_max = 50 WHERE id = '{venue}'"]];
        yield 'ideal range without an end' => ['chk_venues_capacity_ideal', ["UPDATE venues SET capacity_ideal_min = 60 WHERE id = '{venue}'"]];
        yield 'ideal range without a start' => ['chk_venues_capacity_ideal', ["UPDATE venues SET capacity_ideal_max = 90 WHERE id = '{venue}'"]];
        yield 'ideal range from zero' => ['chk_venues_capacity_ideal', ["UPDATE venues SET capacity_ideal_min = 0, capacity_ideal_max = 50 WHERE id = '{venue}'"]];
        yield 'zip of three digits' => ['chk_venues_zip', ["UPDATE venues SET zip = '871' WHERE id = '{venue}'"]];
        yield 'lat outside Switzerland' => ['chk_venues_lat', ["UPDATE venues SET lat = 45.79 WHERE id = '{venue}'"]];
        yield 'lng outside Switzerland' => ['chk_venues_lng', ["UPDATE venues SET lng = 10.61 WHERE id = '{venue}'"]];
        yield 'zip without a town' => ['chk_venues_address', ["UPDATE venues SET town_id = NULL WHERE id = '{venue}'"]];
        yield 'town without a zip' => ['chk_venues_address', ["UPDATE venues SET zip = NULL WHERE id = '{venue}'"]];
        yield 'street without a town' => ['chk_venues_address', ["UPDATE venues SET town_id = NULL, zip = NULL, street = 'Weg 1' WHERE id = '{venue}'"]];
        yield 'lat without lng' => ['chk_venues_coordinates', ["UPDATE venues SET lng = NULL WHERE id = '{venue}'"]];
        yield 'lng without lat' => ['chk_venues_coordinates', ["UPDATE venues SET lat = NULL WHERE id = '{venue}'"]];
        yield 'town-centre flag without coordinates' => ['chk_venues_coordinates_from_town', ["UPDATE venues SET lat = NULL, lng = NULL, coordinates_from_town = TRUE WHERE id = '{venue}'"]];
        yield 'town without a canton' => ['chk_venues_town_canton', ["UPDATE venues SET canton_code = NULL WHERE id = '{venue}'"]];
        yield 'distance above 500 km' => ['chk_venues_distances', ["UPDATE venues SET distance_airport_km = 500.1 WHERE id = '{venue}'"]];
        yield 'negative distance' => ['chk_venues_distances', ["UPDATE venues SET distance_station_km = -0.1 WHERE id = '{venue}'"]];
        yield 'station name without distance' => ['chk_venues_distance_names', ["UPDATE venues SET station_name = 'Stäfa' WHERE id = '{venue}'"]];
        yield 'highway name without distance' => ['chk_venues_distance_names', ["UPDATE venues SET highway_name = 'A3' WHERE id = '{venue}'"]];
        yield 'phone not E.164' => ['chk_venues_phone', ["UPDATE venues SET phone = '044 123 45 67' WHERE id = '{venue}'"]];
        yield 'inquiry email without at' => ['chk_venues_inquiry_email', ["UPDATE venues SET inquiry_email = 'info.example.ch' WHERE id = '{venue}'"]];
        yield 'website without scheme' => ['chk_venues_website', ["UPDATE venues SET website = 'www.example.ch' WHERE id = '{venue}'"]];
        yield 'unknown catering' => ['chk_venues_catering', ["UPDATE venues SET catering = 'allowed' WHERE id = '{venue}'"]];
        yield 'unknown price level' => ['chk_venues_price_level', ["UPDATE venues SET price_level = 'cheap' WHERE id = '{venue}'"]];
        yield 'standing capacity zero' => ['chk_venues_capacity_standing', ["UPDATE venues SET capacity_standing = 0 WHERE id = '{venue}'"]];
        yield 'standing capacity above 50000' => ['chk_venues_capacity_standing', ["UPDATE venues SET capacity_standing = 50001 WHERE id = '{venue}'"]];
        yield 'unknown salutation (#96)' => ['chk_venues_contact_salutation', ["UPDATE venues SET contact_salutation = 'dr' WHERE id = '{venue}'"]];
        yield 'hosts photo without its original (#96)' => ['chk_venues_hosts_photo', ["UPDATE venues SET hosts_photo = '{}' WHERE id = '{venue}'"]];
        yield 'original without a hosts photo' => ['chk_venues_hosts_photo', ["UPDATE venues SET hosts_photo_original = 'cms/1/hosts/a.jpg' WHERE id = '{venue}'"]];
        yield 'unknown party' => ['chk_venues_party', ["UPDATE venues SET party = 'maybe' WHERE id = '{venue}'"]];
        yield 'curfew time with has_curfew NULL' => ['chk_venues_curfew_at', ["UPDATE venues SET curfew_at = '02:00' WHERE id = '{venue}'"]];
        yield 'curfew time with has_curfew false' => ['chk_venues_curfew_at', ["UPDATE venues SET has_curfew = FALSE, curfew_at = '02:00' WHERE id = '{venue}'"]];
        yield 'instagram over http' => ['chk_venues_instagram', ["UPDATE venues SET instagram = 'http://www.instagram.com/testhaus' WHERE id = '{venue}'"]];
        yield 'score without count' => ['chk_venues_rating', ["UPDATE venues SET rating_score = 8.0 WHERE id = '{venue}'"]];
        yield 'count without score' => ['chk_venues_rating', ["UPDATE venues SET rating_count = 3 WHERE id = '{venue}'"]];
        yield 'score above 10' => ['chk_venues_rating', ["UPDATE venues SET rating_score = 10.1, rating_count = 1 WHERE id = '{venue}'"]];
        yield 'negative rating count' => ['chk_venues_rating_count', ["UPDATE venues SET rating_score = 8.0, rating_count = -1 WHERE id = '{venue}'"]];
        yield 'google place ID with a space' => ['chk_venues_google_place_id', ["UPDATE venues SET google_place_id = 'ChIJN1t tDeuEmsRU' WHERE id = '{venue}'"]];
        yield 'google place ID of 9 characters' => ['chk_venues_google_place_id', ["UPDATE venues SET google_place_id = 'ChIJN1t_t' WHERE id = '{venue}'"]];
        yield 'google rating hidden without a place ID' => ['chk_venues_google_rating_hidden', ["UPDATE venues SET google_rating_hidden = TRUE WHERE id = '{venue}'"]];
        yield 'negative room rent from' => ['chk_venues_room_rent_from', ["UPDATE venues SET room_rent_from_rappen = -1 WHERE id = '{venue}'"]];
        yield 'room rent to above CHF 10 million' => ['chk_venues_room_rent_to', ["UPDATE venues SET room_rent_from_rappen = 0, room_rent_to_rappen = 1000000001 WHERE id = '{venue}'"]];
        yield 'minimum spend above CHF 10 million' => ['chk_venues_minimum_spend', ["UPDATE venues SET minimum_spend_rappen = 1000000001 WHERE id = '{venue}'"]];
        yield 'menu above CHF 10000 per guest' => ['chk_venues_menu_from', ["UPDATE venues SET menu_from_rappen = 1000001 WHERE id = '{venue}'"]];
        yield 'room rent to without from' => ['chk_venues_room_rent_range', ["UPDATE venues SET room_rent_to_rappen = 500000 WHERE id = '{venue}'"]];
        yield 'room rent to below from' => ['chk_venues_room_rent_range', ["UPDATE venues SET room_rent_from_rappen = 500000, room_rent_to_rappen = 400000 WHERE id = '{venue}'"]];
        yield 'video from another host' => ['chk_venues_video_url', ["UPDATE venues SET video_url = 'https://example.com/watch?v=dQw4w9WgXcQ' WHERE id = '{venue}'"]];
        yield 'video link not canonical' => ['chk_venues_video_url', ["UPDATE venues SET video_url = 'https://youtu.be/dQw4w9WgXcQ' WHERE id = '{venue}'"]];
        // «Ausstattung» fields (#79)
        yield 'curfew extendable with has_curfew NULL' => ['chk_venues_curfew_extendable', ["UPDATE venues SET curfew_extendable = TRUE WHERE id = '{venue}'"]];
        yield 'curfew extendable with has_curfew false' => ['chk_venues_curfew_extendable', ["UPDATE venues SET has_curfew = FALSE, curfew_extendable = TRUE WHERE id = '{venue}'"]];
        yield 'negative external caterer fee' => ['chk_venues_external_caterer_fee', ["UPDATE venues SET external_caterer_fee_rappen = -1 WHERE id = '{venue}'"]];
        yield 'external caterer fee above CHF 10 million' => ['chk_venues_external_caterer_fee', ["UPDATE venues SET external_caterer_fee_rappen = 1000000001 WHERE id = '{venue}'"]];
        yield 'hotel above 500 km' => ['chk_venues_hotel_nearby_km', ["UPDATE venues SET hotel_nearby_km = 500.1 WHERE id = '{venue}'"]];
        yield 'negative hotel distance' => ['chk_venues_hotel_nearby_km', ["UPDATE venues SET hotel_nearby_km = -0.1 WHERE id = '{venue}'"]];
        yield 'negative corkage' => ['chk_venues_corkage', ["UPDATE venues SET corkage_rappen = -1 WHERE id = '{venue}'"]];
        yield 'corkage above CHF 10 million' => ['chk_venues_corkage', ["UPDATE venues SET corkage_rappen = 1000000001 WHERE id = '{venue}'"]];
        yield 'no overnight rooms' => ['chk_venues_overnight_rooms', ["UPDATE venues SET overnight_rooms = 0 WHERE id = '{venue}'"]];
        yield '5001 overnight rooms' => ['chk_venues_overnight_rooms', ["UPDATE venues SET overnight_rooms = 5001 WHERE id = '{venue}'"]];
        yield 'no parking spaces' => ['chk_venues_parking_spaces', ["UPDATE venues SET parking_spaces = 0 WHERE id = '{venue}'"]];
        yield 'parking spaces above 100000' => ['chk_venues_parking_spaces', ["UPDATE venues SET parking_spaces = 100001 WHERE id = '{venue}'"]];
        yield 'offer ends before it starts' => ['chk_venues_offer_period', ["UPDATE venues SET offer_from = '2027-03-02', offer_until = '2027-03-01' WHERE id = '{venue}'"]];
        yield 'negative room count' => ['chk_venues_room_count', ["UPDATE venues SET room_count = -1 WHERE id = '{venue}'"]];
        yield 'largest room zero' => ['chk_venues_largest_room_m2', ["UPDATE venues SET largest_room_m2 = 0 WHERE id = '{venue}'"]];
        yield 'duplicate number' => ['uk_venues_number', ["INSERT INTO venues (id, number, name, status, capacity_max, zip, town_id, canton_code, lat, lng) OVERRIDING SYSTEM VALUE SELECT gen_random_uuid(), number, 'Kopie', 'published', 10, '8999', '{town}', 'zh', 47.3, 8.5 FROM venues WHERE id = '{venue}'"]];
        yield 'unknown town' => ['fk_venues_town_id', ["UPDATE venues SET town_id = '{missing}' WHERE id = '{venue}'"]];
        yield 'unknown canton' => ['fk_venues_canton_code', ["UPDATE venues SET canton_code = 'xx' WHERE id = '{venue}'"]];
        yield 'town of a venue is not deleted' => ['fk_venues_town_id', ["DELETE FROM towns WHERE id = '{town}'"]];
        yield 'canton of a venue is not deleted' => ['fk_venues_canton_code', [
            "UPDATE venues SET canton_code = 'ju' WHERE id = '{venue}'",
            "DELETE FROM towns WHERE canton_code = 'ju'",
            "DELETE FROM cantons WHERE code = 'ju'",
        ]];
        // Content key and hash (#9)
        yield 'content key taken' => ['uk_venues_content_key', [
            "UPDATE venues SET content_key = 'testhaus' WHERE id = '{venue}'",
            "UPDATE venues SET content_key = 'testhaus' WHERE id = '{venue2}'",
        ]];
        yield 'content key not kebab case' => ['chk_venues_content_key', ["UPDATE venues SET content_key = 'Bad_Key' WHERE id = '{venue}'"]];
        yield 'content hash without key' => ['chk_venues_content_hash', ["UPDATE venues SET content_hash = repeat('a', 64) WHERE id = '{venue}'"]];
        yield 'content hash not hex' => ['chk_venues_content_hash', ["UPDATE venues SET content_key = 'testhaus', content_hash = 'xyz' WHERE id = '{venue}'"]];

        // venue_translations
        yield 'second de translation' => ['uk_venue_translations_venue_id_locale', ["INSERT INTO venue_translations (id, venue_id, locale, slug, summary) VALUES (gen_random_uuid(), '{venue}', 'de', 'testhaus-zwei', 'Kurz.')"]];
        yield 'slug taken in the locale' => ['uk_venue_translations_locale_slug', ["UPDATE venue_translations SET slug = 'testhaus-venues' WHERE venue_id = '{venue2}'"]];
        yield 'upper-case locale' => ['chk_venue_translations_locale', ["UPDATE venue_translations SET locale = 'DE' WHERE venue_id = '{venue}'"]];
        yield 'slug with spaces' => ['chk_venue_translations_slug', ["UPDATE venue_translations SET slug = 'Testhaus Venues' WHERE venue_id = '{venue}'"]];
        yield 'slug with double hyphen' => ['chk_venue_translations_slug', ["UPDATE venue_translations SET slug = 'testhaus--venues' WHERE venue_id = '{venue}'"]];
        yield 'translation of unknown venue' => ['fk_venue_translations_venue_id', ["INSERT INTO venue_translations (id, venue_id, locale, slug, summary) VALUES (gen_random_uuid(), '{missing}', 'fr', 'maison', 'Court.')"]];

        // venue_slug_history
        yield 'history slug taken' => ['uk_venue_slug_history_locale_slug', ["INSERT INTO venue_slug_history (id, venue_id, locale, slug) VALUES (gen_random_uuid(), '{venue2}', 'de', 'altes-testhaus')"]];
        yield 'history locale' => ['chk_venue_slug_history_locale', ["UPDATE venue_slug_history SET locale = 'D1' WHERE venue_id = '{venue}'"]];
        yield 'history slug format' => ['chk_venue_slug_history_slug', ["UPDATE venue_slug_history SET slug = 'Altes_Testhaus' WHERE venue_id = '{venue}'"]];
        yield 'history of unknown venue' => ['fk_venue_slug_history_venue_id', ["INSERT INTO venue_slug_history (id, venue_id, locale, slug) VALUES (gen_random_uuid(), '{missing}', 'de', 'weg')"]];

        // taxonomy_terms
        yield 'duplicate term' => ['pk_taxonomy_terms', ["INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('kind', 'castle', 99)"]];
        yield 'duplicate term position' => ['uk_taxonomy_terms_term_group_position', ["INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('kind', 'igloo', 1)"]];
        yield 'duplicate primary position' => ['uk_taxonomy_terms_term_group_primary_position', ["INSERT INTO taxonomy_terms (term_group, code, position, primary_position) VALUES ('kind', 'igloo', 98, 1), ('kind', 'treehouse', 99, 1)"]];
        yield 'unknown term group' => ['chk_taxonomy_terms_term_group', ["INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('colour', 'red', 1)"]];
        yield 'the group removed by #59' => ['chk_taxonomy_terms_term_group', ["INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('building', 'castle', 1)"]];
        yield 'term code not snake case' => ['chk_taxonomy_terms_code', ["INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('kind', 'Igloo-Bar', 99)"]];
        yield 'term position zero' => ['chk_taxonomy_terms_position', ["INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('kind', 'igloo', 0)"]];
        yield 'primary position zero' => ['chk_taxonomy_terms_primary_position', ["INSERT INTO taxonomy_terms (term_group, code, position, primary_position) VALUES ('kind', 'igloo', 99, 0)"]];

        // venue_terms
        yield 'term assigned twice' => ['pk_venue_terms', ["INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES ('{venue}', 'kind', 'castle')"]];
        yield 'second main setting' => ['uk_venue_terms_venue_id_term_group_main', ["UPDATE venue_terms SET is_main = TRUE WHERE venue_id = '{venue}' AND term_code = 'city'"]];
        yield 'second usage (#83)' => ['uk_venue_terms_venue_id_usage', ["INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES ('{venue}', 'usage', 'exclusive')", "INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES ('{venue}', 'usage', 'multiple_weddings')"]];
        yield 'term of unknown venue' => ['fk_venue_terms_venue_id', ["INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES ('{missing}', 'kind', 'villa')"]];
        yield 'unknown term' => ['fk_venue_terms_term', ["INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES ('{venue}', 'kind', 'spaceship')"]];
        yield 'term in the wrong group' => ['fk_venue_terms_term', ["INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES ('{venue}', 'setting', 'castle')"]];
        yield 'used term is not deleted' => ['fk_venue_terms_term', ["DELETE FROM taxonomy_terms WHERE term_group = 'kind' AND code = 'castle'"]];

        // venue_rating_highlights
        yield 'highlight position taken' => ['pk_venue_rating_highlights', ["INSERT INTO venue_rating_highlights (venue_id, position, code) VALUES ('{venue}', 1, 'value')"]];
        yield 'highlight twice' => ['uk_venue_rating_highlights_venue_id_code', ["INSERT INTO venue_rating_highlights (venue_id, position, code) VALUES ('{venue}', 2, 'food')"]];
        yield 'fourth highlight' => ['chk_venue_rating_highlights_position', ["INSERT INTO venue_rating_highlights (venue_id, position, code) VALUES ('{venue}', 4, 'value')"]];
        yield 'unknown highlight' => ['chk_venue_rating_highlights_code', ["INSERT INTO venue_rating_highlights (venue_id, position, code) VALUES ('{venue}', 2, 'wifi')"]];
        yield 'highlight of unknown venue' => ['fk_venue_rating_highlights_venue_id', ["INSERT INTO venue_rating_highlights (venue_id, position, code) VALUES ('{missing}', 1, 'food')"]];

        // venue_reviews
        yield 'review locale' => ['chk_venue_reviews_locale', ["UPDATE venue_reviews SET locale = '' WHERE venue_id = '{venue}'"]];
        yield 'unknown reviewer role' => ['chk_venue_reviews_role', ["UPDATE venue_reviews SET role = 'owner_f' WHERE venue_id = '{venue}'"]];
        yield 'review month not on day 1' => ['chk_venue_reviews_reviewed_month', ["UPDATE venue_reviews SET reviewed_month = '2026-05-02' WHERE venue_id = '{venue}'"]];
        yield 'review of unknown venue' => ['fk_venue_reviews_venue_id', ["INSERT INTO venue_reviews (id, venue_id, locale, first_name, role, reviewed_month, text) VALUES (gen_random_uuid(), '{missing}', 'de', 'Ben', 'visitor_m', '2026-05-01', 'Gut.')"]];

        // rooms
        yield 'room position taken' => ['uk_rooms_venue_id_position', ["INSERT INTO rooms (id, venue_id, position) VALUES (gen_random_uuid(), '{venue}', 1)"]];
        yield 'room position zero' => ['chk_rooms_position', ["UPDATE rooms SET position = 0 WHERE id = '{room}'"]];
        yield 'room area zero' => ['chk_rooms_area_m2', ["UPDATE rooms SET area_m2 = 0 WHERE id = '{room}'"]];
        yield 'banquet zero' => ['chk_rooms_capacity_banquet', ["UPDATE rooms SET capacity_banquet_min = 0 WHERE id = '{room}'"]];
        yield 'banquet min above max' => ['chk_rooms_capacity_banquet', ["UPDATE rooms SET capacity_banquet_min = 80, capacity_banquet_max = 40 WHERE id = '{room}'"]];
        yield 'apero above 50000' => ['chk_rooms_capacity_apero', ["UPDATE rooms SET capacity_apero_max = 50001 WHERE id = '{room}'"]];
        yield 'apero zero' => ['chk_rooms_capacity_apero', ["UPDATE rooms SET capacity_apero_max = 0 WHERE id = '{room}'"]];
        yield 'room key taken in the venue' => ['uk_rooms_venue_id_content_key', [
            "UPDATE rooms SET content_key = 'saal' WHERE id = '{room}'",
            "INSERT INTO rooms (id, venue_id, position, content_key) VALUES (gen_random_uuid(), '{venue}', 2, 'saal')",
        ]];
        yield 'room key not kebab case' => ['chk_rooms_content_key', ["UPDATE rooms SET content_key = 'Gross Saal' WHERE id = '{room}'"]];
        yield 'room of unknown venue' => ['fk_rooms_venue_id', ["INSERT INTO rooms (id, venue_id, position) VALUES (gen_random_uuid(), '{missing}', 1)"]];

        // room_translations
        yield 'second de room name' => ['uk_room_translations_room_id_locale', ["INSERT INTO room_translations (id, room_id, locale, name) VALUES (gen_random_uuid(), '{room}', 'de', 'Foyer')"]];
        yield 'room translation locale' => ['chk_room_translations_locale', ["UPDATE room_translations SET locale = 'D' WHERE room_id = '{room}'"]];
        yield 'translation of unknown room' => ['fk_room_translations_room_id', ["INSERT INTO room_translations (id, room_id, locale, name) VALUES (gen_random_uuid(), '{missing}', 'de', 'Foyer')"]];

        // venue_documents
        yield 'document position taken' => ['uk_venue_documents_venue_id_position', ["INSERT INTO venue_documents (id, venue_id, position, path, size_bytes) VALUES (gen_random_uuid(), '{venue}', 1, 'demo/b.pdf', 10)"]];
        yield 'document position zero' => ['chk_venue_documents_position', ["UPDATE venue_documents SET position = 0 WHERE id = '{doc}'"]];
        yield 'document not a pdf' => ['chk_venue_documents_path', ["UPDATE venue_documents SET path = 'demo/a.docx' WHERE id = '{doc}'"]];
        yield 'empty document' => ['chk_venue_documents_size_bytes', ["UPDATE venue_documents SET size_bytes = 0 WHERE id = '{doc}'"]];
        yield 'document of unknown venue' => ['fk_venue_documents_venue_id', ["INSERT INTO venue_documents (id, venue_id, position, path, size_bytes) VALUES (gen_random_uuid(), '{missing}', 1, 'demo/b.pdf', 10)"]];

        // venue_document_translations
        yield 'second de document title' => ['uk_venue_document_translations_venue_document_id_locale', ["INSERT INTO venue_document_translations (id, venue_document_id, locale, title) VALUES (gen_random_uuid(), '{doc}', 'de', 'Menü')"]];
        yield 'document title locale' => ['chk_venue_document_translations_locale', ["UPDATE venue_document_translations SET locale = '12' WHERE venue_document_id = '{doc}'"]];
        yield 'title of unknown document' => ['fk_venue_document_translations_venue_document_id', ["INSERT INTO venue_document_translations (id, venue_document_id, locale, title) VALUES (gen_random_uuid(), '{missing}', 'de', 'Menü')"]];

        // venue_photos
        yield 'venue photo position taken (NULLS NOT DISTINCT)' => ['uk_venue_photos_venue_id_room_id_position', ["INSERT INTO venue_photos (id, venue_id, room_id, position, original_path, {photo-cols}) VALUES (gen_random_uuid(), '{venue}', NULL, 1, 'demo/c.jpg', {photo-vals})"]];
        yield 'room photo position taken' => ['uk_venue_photos_venue_id_room_id_position', ["INSERT INTO venue_photos (id, venue_id, room_id, position, original_path, {photo-cols}) VALUES (gen_random_uuid(), '{venue}', '{room}', 1, 'demo/c.jpg', {photo-vals})"]];
        yield 'photo position zero' => ['chk_venue_photos_position', ["UPDATE venue_photos SET position = 0 WHERE id = '{photo}'"]];
        yield 'photo of unknown venue' => ['fk_venue_photos_venue_id', ["INSERT INTO venue_photos (id, venue_id, position, original_path, {photo-cols}) VALUES (gen_random_uuid(), '{missing}', 1, 'demo/c.jpg', {photo-vals})"]];
        yield 'photo width zero' => ['chk_venue_photos_width', ["UPDATE venue_photos SET width = 0 WHERE id = '{photo}'"]];
        yield 'photo height negative' => ['chk_venue_photos_height', ["UPDATE venue_photos SET height = -1 WHERE id = '{photo}'"]];
        yield 'dominant colour upper case' => ['chk_venue_photos_dominant_color', ["UPDATE venue_photos SET dominant_color = '#B9A58C' WHERE id = '{photo}'"]];
        yield 'dominant colour without hash' => ['chk_venue_photos_dominant_color', ["UPDATE venue_photos SET dominant_color = 'b9a58c' WHERE id = '{photo}'"]];
        yield 'variants a list' => ['chk_venue_photos_variants', ["UPDATE venue_photos SET variants = '[]' WHERE id = '{photo}'"]];
        yield 'variants without widths' => ['chk_venue_photos_variants', ["UPDATE venue_photos SET variants = '{\"widths\": [], \"formats\": [\"jpg\"]}' WHERE id = '{photo}'"]];
        yield 'variants without jpg' => ['chk_venue_photos_variants', ["UPDATE venue_photos SET variants = '{\"widths\": [360], \"formats\": [\"webp\"]}' WHERE id = '{photo}'"]];
        yield 'variants without widths key' => ['chk_venue_photos_variants', ["UPDATE venue_photos SET variants = '{\"formats\": [\"jpg\"]}' WHERE id = '{photo}'"]];
        yield 'variants widths a number' => ['chk_venue_photos_variants', ["UPDATE venue_photos SET variants = '{\"widths\": 360, \"formats\": [\"jpg\"]}' WHERE id = '{photo}'"]];
        yield 'photo of unknown room' => ['fk_venue_photos_room_id', ["INSERT INTO venue_photos (id, venue_id, room_id, position, original_path, {photo-cols}) VALUES (gen_random_uuid(), '{venue}', '{missing}', 2, 'demo/c.jpg', {photo-vals})"]];

        // venue_photo_translations
        yield 'second de alt' => ['uk_venue_photo_translations_venue_photo_id_locale', ["INSERT INTO venue_photo_translations (id, venue_photo_id, locale, alt) VALUES (gen_random_uuid(), '{photo}', 'de', 'Garten')"]];
        yield 'alt locale' => ['chk_venue_photo_translations_locale', ["UPDATE venue_photo_translations SET locale = 'De' WHERE venue_photo_id = '{photo}'"]];
        yield 'alt of unknown photo' => ['fk_venue_photo_translations_venue_photo_id', ["INSERT INTO venue_photo_translations (id, venue_photo_id, locale, alt) VALUES (gen_random_uuid(), '{missing}', 'de', 'Garten')"]];

        // venue_wedding_packages (#70)
        yield 'package position taken' => ['uk_venue_wedding_packages_venue_id_position', ["INSERT INTO venue_wedding_packages (id, venue_id, position, title, price_rappen, price_unit) VALUES (gen_random_uuid(), '{venue}', 1, 'Brunch', 0, 'flat')"]];
        yield 'package position 21' => ['chk_venue_wedding_packages_position', ["UPDATE venue_wedding_packages SET position = 21 WHERE id = '{package}'"]];
        yield 'package position zero' => ['chk_venue_wedding_packages_position', ["UPDATE venue_wedding_packages SET position = 0 WHERE id = '{package}'"]];
        yield 'blank package title' => ['chk_venue_wedding_packages_title', ["UPDATE venue_wedding_packages SET title = '   ' WHERE id = '{package}'"]];
        yield 'unknown price unit' => ['chk_venue_wedding_packages_price_unit', ["UPDATE venue_wedding_packages SET price_unit = 'per_table' WHERE id = '{package}'"]];
        yield 'negative package price' => ['chk_venue_wedding_packages_price', ["UPDATE venue_wedding_packages SET price_rappen = -1 WHERE id = '{package}'"]];
        yield 'price per guest above CHF 10000' => ['chk_venue_wedding_packages_price', ["UPDATE venue_wedding_packages SET price_rappen = 1000001 WHERE id = '{package}'"]];
        yield 'flat price above CHF 10 million' => ['chk_venue_wedding_packages_price', ["UPDATE venue_wedding_packages SET price_unit = 'flat', price_rappen = 1000000001 WHERE id = '{package}'"]];
        yield 'package content above 2000 characters' => ['chk_venue_wedding_packages_content', ["UPDATE venue_wedding_packages SET content = repeat('a', 2001) WHERE id = '{package}'"]];
        yield 'package for no guests' => ['chk_venue_wedding_packages_min_guests', ["UPDATE venue_wedding_packages SET min_guests = 0 WHERE id = '{package}'"]];
        yield 'package for 5001 guests' => ['chk_venue_wedding_packages_min_guests', ["UPDATE venue_wedding_packages SET min_guests = 5001 WHERE id = '{package}'"]];
        yield 'package of unknown venue' => ['fk_venue_wedding_packages_venue_id', ["INSERT INTO venue_wedding_packages (id, venue_id, position, title, price_rappen, price_unit) VALUES (gen_random_uuid(), '{missing}', 1, 'Brunch', 0, 'flat')"]];

        // venue_partners (#70)
        yield 'partner position taken' => ['uk_venue_partners_venue_id_position', ["INSERT INTO venue_partners (id, venue_id, position, category, name) VALUES (gen_random_uuid(), '{venue}', 1, 'dj', 'DJ Fiktiv')"]];
        yield 'partner position 31' => ['chk_venue_partners_position', ["UPDATE venue_partners SET position = 31 WHERE id = '{partner}'"]];
        yield 'partner position zero' => ['chk_venue_partners_position', ["UPDATE venue_partners SET position = 0 WHERE id = '{partner}'"]];
        yield 'unknown partner category' => ['chk_venue_partners_category', ["UPDATE venue_partners SET category = 'bakery' WHERE id = '{partner}'"]];
        yield 'blank partner name' => ['chk_venue_partners_name', ["UPDATE venue_partners SET name = '  ' WHERE id = '{partner}'"]];
        yield 'partner website without http' => ['chk_venue_partners_website', ["UPDATE venue_partners SET website = 'ftp://example.ch' WHERE id = '{partner}'"]];
        yield 'partner of unknown venue' => ['fk_venue_partners_venue_id', ["INSERT INTO venue_partners (id, venue_id, position, category, name) VALUES (gen_random_uuid(), '{missing}', 1, 'dj', 'DJ Fiktiv')"]];

        // venue_faq_entries (#83)
        yield 'faq position taken' => ['uk_venue_faq_entries_venue_id_position', ["INSERT INTO venue_faq_entries (id, venue_id, position, question, answer) VALUES (gen_random_uuid(), '{venue}', 1, 'Frage?', 'Antwort.')"]];
        yield 'faq position 21' => ['chk_venue_faq_entries_position', ["UPDATE venue_faq_entries SET position = 21 WHERE id = '{faq}'"]];
        yield 'faq position zero' => ['chk_venue_faq_entries_position', ["UPDATE venue_faq_entries SET position = 0 WHERE id = '{faq}'"]];
        yield 'blank faq question' => ['chk_venue_faq_entries_question', ["UPDATE venue_faq_entries SET question = '  ' WHERE id = '{faq}'"]];
        yield 'blank faq answer' => ['chk_venue_faq_entries_answer', ["UPDATE venue_faq_entries SET answer = '' WHERE id = '{faq}'"]];
        yield 'faq of unknown venue' => ['fk_venue_faq_entries_venue_id', ["INSERT INTO venue_faq_entries (id, venue_id, position, question, answer) VALUES (gen_random_uuid(), '{missing}', 1, 'Frage?', 'Antwort.')"]];
    }

    /**
     * Boundary values and combinations the constraints must let through.
     *
     * @return iterable<string, array{list<string>}>
     */
    public static function acceptances(): iterable
    {
        yield 'a paid package with an award' => [["UPDATE venues SET package = 'premium', award = 'beliebte_location' WHERE id = '{venue}'", "UPDATE venues SET package = 'standard', award = 'empfehlung' WHERE id = '{venue}'"]];
        yield 'a granted paid package (issue #23)' => [["UPDATE venues SET package = 'premium', package_granted = TRUE WHERE id = '{venue}'", "UPDATE venues SET package = 'standard' WHERE id = '{venue}'"]];
        yield 'an award on a free venue' => [["UPDATE venues SET package = 'free', award = 'empfehlung' WHERE id = '{venue}'"]];
        yield 'capacity 1 to 50000' => [["UPDATE venues SET capacity_min = 1, capacity_max = 50000 WHERE id = '{venue}'"]];
        yield 'capacity min equals max' => [["UPDATE venues SET capacity_min = 100 WHERE id = '{venue}'"]];
        yield 'ideal range inside minimum and maximum (#90)' => [[
            "UPDATE venues SET capacity_ideal_min = 60, capacity_ideal_max = 90 WHERE id = '{venue}'",
            "UPDATE venues SET capacity_min = 60, capacity_ideal_max = 100 WHERE id = '{venue}'",
            "UPDATE venues SET capacity_ideal_min = 80, capacity_ideal_max = 80 WHERE id = '{venue}'",
        ]];
        yield 'a furniture partner (#90)' => [["UPDATE venue_partners SET category = 'furniture' WHERE id = '{partner}'"]];
        yield 'Swiss box corners' => [["UPDATE venues SET lat = 45.8, lng = 10.6 WHERE id = '{venue}'", "UPDATE venues SET lat = 47.9, lng = 5.9 WHERE id = '{venue}'"]];
        yield 'no location at all' => [["UPDATE venues SET town_id = NULL, zip = NULL, street = NULL, canton_code = NULL, lat = NULL, lng = NULL WHERE id = '{venue}'"]];
        yield 'canton only' => [["UPDATE venues SET town_id = NULL, zip = NULL, street = NULL, lat = NULL, lng = NULL WHERE id = '{venue}'"]];
        yield 'town-centre coordinates' => [["UPDATE venues SET coordinates_from_town = TRUE, cms_edited_at = CURRENT_TIMESTAMP WHERE id = '{venue}'"]];
        yield 'coordinates without a town' => [["UPDATE venues SET town_id = NULL, zip = NULL, street = NULL WHERE id = '{venue}'"]];
        yield 'distances 0 and 500 with names' => [["UPDATE venues SET distance_station_km = 0, station_name = 'Stäfa', distance_highway_km = 500, highway_name = 'A3', distance_airport_km = 12.5, airport_name = NULL WHERE id = '{venue}'"]];
        yield 'contact fields' => [["UPDATE venues SET phone = '+41441234567', inquiry_email = 'info@example.ch', website = 'https://example.ch', contact_person = 'Frau Muster' WHERE id = '{venue}'"]];
        yield 'rating 0 and 10 with count 0' => [["UPDATE venues SET rating_score = 0, rating_count = 0 WHERE id = '{venue}'", "UPDATE venues SET rating_score = 10.0, rating_count = 4766 WHERE id = '{venue}'"]];
        yield 'room facts at their bounds' => [["UPDATE venues SET room_count = 0, largest_room_m2 = 50000 WHERE id = '{venue}'"]];
        yield 'catering, corkage, rooms and parking at their bounds (#83)' => [[
            "UPDATE venues SET catering = 'in_house', corkage_rappen = 0, overnight_rooms = 1, parking_spaces = 1, parking_free = TRUE WHERE id = '{venue}'",
            "UPDATE venues SET catering = 'in_house_or_own', corkage_rappen = 1000000000, overnight_rooms = 5000, parking_spaces = 100000, parking_free = FALSE WHERE id = '{venue}'",
            "UPDATE venues SET catering = 'own_only', corkage_rappen = NULL, overnight_rooms = NULL, parking_spaces = NULL, parking_free = NULL WHERE id = '{venue}'",
            "UPDATE venues SET catering = 'fixed_partner' WHERE id = '{venue}'",
        ]];
        yield 'Ausstattung fields at their bounds (#79)' => [[
            "UPDATE venues SET has_curfew = TRUE, curfew_extendable = TRUE, external_caterer_fee_rappen = 1000000000, hotel_nearby_km = 500, offer_from = '2027-03-01', offer_until = '2027-03-01', legal_name = repeat('a', 150), billing_address = repeat('a', 500) WHERE id = '{venue}'",
            "UPDATE venues SET has_curfew = FALSE, curfew_extendable = FALSE, external_caterer_fee_rappen = 0, hotel_nearby_km = 0, offer_from = NULL, offer_until = '2027-03-01' WHERE id = '{venue}'",
            "UPDATE venues SET has_curfew = NULL, curfew_extendable = NULL, offer_from = '2027-03-01', offer_until = NULL WHERE id = '{venue}'",
            "UPDATE venue_translations SET offer_text = repeat('a', 160) WHERE venue_id = '{venue}'",
        ]];
        yield 'wedding facts at their bounds' => [["UPDATE venues SET price_level = 'exclusive', capacity_standing = 50000, party = 'limited', has_curfew = TRUE, curfew_at = '00:00', instagram = 'https://www.instagram.com/testhaus' WHERE id = '{venue}'"]];
        yield 'same slug in another locale' => [["INSERT INTO venue_translations (id, venue_id, locale, slug, summary) VALUES (gen_random_uuid(), '{venue2}', 'fr', 'testhaus-venues', 'Court.')"]];
        yield 'many terms without primary position' => [["INSERT INTO taxonomy_terms (term_group, code, position) VALUES ('kind', 'igloo', 14), ('kind', 'treehouse', 15)"]];
        yield 'the same main setting and kind on another venue' => [["INSERT INTO venue_terms (venue_id, term_group, term_code, is_main) VALUES ('{venue2}', 'kind', 'castle', FALSE), ('{venue2}', 'setting', 'lake', TRUE), ('{venue2}', 'setting', 'city', FALSE)"]];
        yield 'one usage on each of two venues (#83)' => [["INSERT INTO venue_terms (venue_id, term_group, term_code) VALUES ('{venue}', 'usage', 'exclusive'), ('{venue2}', 'usage', 'exclusive')"]];
        yield 'three highlights' => [["INSERT INTO venue_rating_highlights (venue_id, position, code) VALUES ('{venue}', 2, 'value'), ('{venue}', 3, 'location')"]];
        yield 'room at its bounds' => [["UPDATE rooms SET area_m2 = 50000, capacity_banquet_min = 1, capacity_banquet_max = 50000, capacity_apero_max = 1, daylight = TRUE WHERE id = '{room}'", "UPDATE rooms SET capacity_banquet_min = 20, capacity_banquet_max = 20, capacity_apero_max = 50000, daylight = FALSE WHERE id = '{room}'"]];
        yield 'photo with a single width in webp and jpg' => [["UPDATE venue_photos SET width = 300, height = 1, dominant_color = '#000000', variants = '{\"widths\": [300], \"formats\": [\"webp\", \"jpg\"]}' WHERE id = '{photo}'"]];
        yield 'content key and hash' => [["UPDATE venues SET content_key = 'testhaus-8999', content_hash = repeat('0f', 32) WHERE id = '{venue}'", "UPDATE venues SET content_key = NULL, content_hash = NULL WHERE id = '{venue}'"]];
        yield 'same room key in two venues' => [["UPDATE rooms SET content_key = 'saal' WHERE id = '{room}'", "INSERT INTO rooms (id, venue_id, position, content_key) VALUES (gen_random_uuid(), '{venue2}', 1, 'saal')"]];
        yield 'packages at their bounds' => [["UPDATE venue_wedding_packages SET position = 20, price_rappen = 1000000, content = repeat('a', 2000), min_guests = 5000 WHERE id = '{package}'", "UPDATE venue_wedding_packages SET price_unit = 'flat', price_rappen = 1000000000, min_guests = 1 WHERE id = '{package}'", "INSERT INTO venue_wedding_packages (id, venue_id, position, title, price_rappen, price_unit) VALUES (gen_random_uuid(), '{venue}', 1, 'Gratis', 0, 'flat')"]];
        yield 'faq entries at their bounds' => [["UPDATE venue_faq_entries SET position = 20, question = repeat('f', 200), answer = repeat('a', 1000) WHERE id = '{faq}'", "INSERT INTO venue_faq_entries (id, venue_id, position, question, answer) VALUES (gen_random_uuid(), '{venue}', 1, 'Frage?', 'A')"]];
        yield 'partners at their bounds' => [["UPDATE venue_partners SET position = 30, website = 'http://example.ch' WHERE id = '{partner}'", "INSERT INTO venue_partners (id, venue_id, position, category, name, website) VALUES (gen_random_uuid(), '{venue}', 1, 'officiant', 'Trauredner Muster', NULL)"]];
        yield 'second venue photo' => [["INSERT INTO venue_photos (id, venue_id, room_id, position, original_path, {photo-cols}) VALUES (gen_random_uuid(), '{venue}', NULL, 2, 'demo/c.jpg', {photo-vals}), (gen_random_uuid(), '{venue2}', NULL, 1, 'demo/d.jpg', {photo-vals})"]];
    }

    /**
     * @param list<string> $statements
     */
    #[DataProvider('rejections')]
    public function test_constraint_rejects(string $constraint, array $statements, ?string $message = null): void
    {
        $last = array_pop($statements);
        self::assertNotNull($last);
        foreach ($statements as $sql) {
            $this->sql($sql);
        }

        try {
            $this->sql($last);
            self::fail(\sprintf('The statement should violate %s.', $constraint));
        } catch (DriverException $exception) {
            self::assertStringContainsString($message ?? '"'.$constraint.'"', $exception->getMessage());
        }
    }

    /**
     * @param list<string> $statements
     */
    #[DataProvider('acceptances')]
    public function test_constraints_accept(array $statements): void
    {
        foreach ($statements as $sql) {
            self::assertGreaterThan(0, $this->sql($sql), $sql);
        }
    }

    public function test_every_constraint_has_a_rejection_case(): void
    {
        $tables = "'".implode("', '", self::TABLES)."'";
        $constraints = $this->connection->fetchFirstColumn(
            "SELECT conname FROM pg_constraint WHERE conrelid::regclass::text IN ({$tables}) AND contype IN ('c', 'u', 'f')",
        );
        $primaryKeys = $this->connection->fetchFirstColumn(
            "SELECT conname FROM pg_constraint WHERE conrelid::regclass::text IN ({$tables}) AND contype = 'p'",
        );
        // The partial unique on venue_terms is an index, not a constraint.
        $uniqueIndexes = $this->connection->fetchFirstColumn(
            "SELECT indexname FROM pg_indexes WHERE tablename IN ({$tables}) AND indexname LIKE 'uk\\_%'",
        );
        $names = array_values(array_unique([...$constraints, ...$uniqueIndexes]));
        $tested = array_values(array_unique(array_map(static fn (array $case): string => $case[0], iterator_to_array(self::rejections()))));

        self::assertContains('uk_venue_terms_venue_id_term_group_main', $names);
        self::assertCount(16, $primaryKeys);
        foreach ($names as $name) {
            self::assertContains($name, $tested, $name.' has no rejection case');
        }
        foreach ($tested as $name) {
            self::assertContains($name, [...$names, ...$primaryKeys], $name.' is not a constraint of the schema');
        }
    }

    public function test_deleting_a_venue_cascades_to_every_child_table(): void
    {
        $this->sql("INSERT INTO venue_photo_translations (id, venue_photo_id, locale, alt) SELECT gen_random_uuid(), id, 'de', 'Saal' FROM venue_photos WHERE room_id = '{room}'");
        $before = $this->childRowCounts();
        foreach ($before as $table => $count) {
            self::assertGreaterThan(0, $count, $table);
        }

        $this->sql("DELETE FROM venues WHERE id = '{venue}'");

        self::assertSame(array_fill_keys(array_keys($before), 0), $this->childRowCounts());
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT count(*) FROM venue_translations WHERE venue_id = '".self::IDS['{venue2}']."'"));
    }

    public function test_deleting_a_room_removes_its_photos_and_names(): void
    {
        $this->sql("DELETE FROM rooms WHERE id = '{room}'");

        self::assertSame(0, (int) $this->connection->fetchOne("SELECT count(*) FROM venue_photos WHERE room_id IS NOT NULL AND venue_id = '".self::IDS['{venue}']."'"));
        self::assertSame(0, (int) $this->connection->fetchOne("SELECT count(*) FROM room_translations WHERE room_id = '".self::IDS['{room}']."'"));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT count(*) FROM venue_photos WHERE venue_id = '".self::IDS['{venue}']."'"));
    }

    public function test_package_rank_is_generated_from_the_package(): void
    {
        self::assertSame(
            ['free', 3],
            $this->connection->fetchNumeric("SELECT package, package_rank FROM venues WHERE id = '".self::IDS['{venue}']."'"),
            'A venue inserted without a package is free.',
        );

        foreach (Package::cases() as $package) {
            $this->sql("UPDATE venues SET package = '{$package->value}' WHERE id = '{venue}'");

            self::assertSame($package->rank(), (int) $this->connection->fetchOne("SELECT package_rank FROM venues WHERE id = '".self::IDS['{venue}']."'"), $package->value);
        }
    }

    public function test_number_is_assigned_on_insert_and_cannot_be_chosen(): void
    {
        $numbers = $this->connection->fetchFirstColumn("SELECT number FROM venues WHERE id IN ('".self::IDS['{venue}']."', '".self::IDS['{venue2}']."') ORDER BY name");
        self::assertCount(2, $numbers);
        self::assertGreaterThan((int) $numbers[0], (int) $numbers[1]);

        try {
            $this->sql("INSERT INTO venues (id, number, name, status, capacity_max, zip, town_id, canton_code, lat, lng) VALUES (gen_random_uuid(), 424242, 'Wunschnummer', 'published', 10, '8999', '{town}', 'zh', 47.3, 8.5)");
            self::fail('An explicit number should be rejected (GENERATED ALWAYS).');
        } catch (DriverException $exception) {
            self::assertStringContainsString('"number"', $exception->getMessage());
        }
    }

    /**
     * @return array<string, int>
     */
    private function childRowCounts(): array
    {
        $venue = self::IDS['{venue}'];
        $queries = [
            'venue_translations' => "SELECT count(*) FROM venue_translations WHERE venue_id = '{$venue}'",
            'venue_slug_history' => "SELECT count(*) FROM venue_slug_history WHERE venue_id = '{$venue}'",
            'venue_terms' => "SELECT count(*) FROM venue_terms WHERE venue_id = '{$venue}'",
            'venue_rating_highlights' => "SELECT count(*) FROM venue_rating_highlights WHERE venue_id = '{$venue}'",
            'venue_reviews' => "SELECT count(*) FROM venue_reviews WHERE venue_id = '{$venue}'",
            'rooms' => "SELECT count(*) FROM rooms WHERE venue_id = '{$venue}'",
            'room_translations' => "SELECT count(*) FROM room_translations WHERE room_id = '".self::IDS['{room}']."'",
            'venue_documents' => "SELECT count(*) FROM venue_documents WHERE venue_id = '{$venue}'",
            'venue_document_translations' => "SELECT count(*) FROM venue_document_translations WHERE venue_document_id = '".self::IDS['{doc}']."'",
            'venue_photos' => "SELECT count(*) FROM venue_photos WHERE venue_id = '{$venue}'",
            'venue_photo_translations (venue photo)' => "SELECT count(*) FROM venue_photo_translations WHERE venue_photo_id = '".self::IDS['{photo}']."'",
            'venue_wedding_packages' => "SELECT count(*) FROM venue_wedding_packages WHERE venue_id = '{$venue}'",
            'venue_partners' => "SELECT count(*) FROM venue_partners WHERE venue_id = '{$venue}'",
            'venue_faq_entries' => "SELECT count(*) FROM venue_faq_entries WHERE venue_id = '{$venue}'",
            'venue_photo_translations (room photo)' => 'SELECT count(*) FROM venue_photo_translations t JOIN venue_photos p ON p.id = t.venue_photo_id WHERE p.room_id = \''.self::IDS['{room}']."'",
        ];

        return array_map(fn (string $sql): int => (int) $this->connection->fetchOne($sql), $queries);
    }

    private function sql(string $sql): int
    {
        return (int) $this->connection->executeStatement(strtr($sql, [...self::IDS, ...self::PHOTO_COLUMNS]));
    }
}
