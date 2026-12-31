<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Venues\ContentSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * docs/content-format.schema.json through ContentSchema: a complete document passes, and
 * each failure names its JSON pointer.
 */
final class ContentSchemaTest extends TestCase
{
    /**
     * Every field of the format, fictional values.
     *
     * @return array<string, mixed>
     */
    public static function full(): array
    {
        return [
            'name' => 'Schloss Beispiel',
            'package' => 'premium',
            'award' => 'empfehlung',
            'main_kind' => 'castle',
            'status' => 'published',
            'price_level' => 'medium',
            'apero_location' => true,
            'prices' => ['external_caterer_fee' => 500, 'corkage' => 15],
            'capacity' => ['min' => 20, 'ideal_min' => 60, 'ideal_max' => 90, 'max' => 180, 'standing' => 180],
            'address' => ['street' => 'Seestrasse 1', 'zip' => '8001', 'town' => 'Zürich', 'canton' => 'zh'],
            'geo' => ['lat' => 47.37, 'lng' => 8.54],
            'distances' => [
                'station' => ['km' => 0.9, 'name' => 'Bahnhof Beispiel'],
                'highway' => ['km' => 3.2, 'name' => 'A1'],
                'airport' => ['km' => 12.0],
            ],
            'contact' => ['phone' => '+41441234567', 'inquiry_email' => 'anfragen@example.ch', 'website' => 'https://example.ch', 'contact_person' => 'Anna Muster', 'salutation' => 'ms', 'hosts_photo' => 'gastgeber.jpg', 'instagram' => 'https://www.instagram.com/schloss.beispiel'],
            'overnight' => ['hotel_nearby_km' => 1.5, 'rooms' => 12],
            'catering' => 'in_house_or_own',
            'parking' => ['spaces' => 40, 'free' => true],
            'party' => ['allowed' => 'limited', 'has_curfew' => true, 'curfew_at' => '02:00'],
            'terms' => [
                'setting' => ['lake'], 'kind' => ['hotel', 'restaurant'], 'style' => ['romantic'], 'surroundings' => ['garden'],
                'ceremony' => ['free_ceremony'], 'amenity' => ['overnight', 'dance_floor', 'parking', 'corkage'], 'dining' => ['vegan'], 'usage' => ['exclusive'], 'language' => ['de', 'gsw'],
                'service' => ['furniture_included'],
            ],
            'main_terms' => ['setting' => 'lake'],
            'translations' => ['de' => [
                'summary' => 'Kurz.', 'description' => 'Lang.', 'meta_description' => 'Meta.', 'parking_text' => 'Parkplätze.',
                'ambience' => 'Romantisch am See', 'party_note' => 'Musik bis 2 Uhr.', 'custom_kind' => null, 'languages_other' => 'Rätoromanisch',
            ]],
            'photos' => [['file' => 'aussen.jpg', 'alt' => ['de' => 'Schloss am See']], ['file' => 'innen.PNG']],
            'rooms' => [[
                'key' => 'rittersaal',
                'translations' => ['de' => ['name' => 'Rittersaal', 'description' => 'Gross.']],
                'area_m2' => 180,
                'daylight' => true,
                'seating' => ['banquet' => ['min' => 20, 'max' => 100], 'apero' => ['max' => 150]],
                'photos' => [['file' => 'saal.webp']],
            ]],
            'documents' => [['file' => 'preisliste.pdf', 'title' => ['de' => 'Preisliste']]],
            'faq_entries' => [['question' => 'Dürfen Hunde mit?', 'answer' => "Ja, an der Leine.\nIm Saal nicht."]],
        ];
    }

    public function test_a_complete_document_is_valid(): void
    {
        self::assertSame([], self::schema()->validate(self::object(self::full())));
    }

    /** #90: null for both clears the range, so the schema lets it through. */
    public function test_an_ideal_range_of_nulls_is_valid(): void
    {
        self::assertSame([], self::schema()->validate(self::object(['capacity' => ['max' => 180, 'ideal_min' => null, 'ideal_max' => null]] + self::full())));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function failures(): iterable
    {
        $full = self::full();
        $set = static function (array $data, string $path, mixed $value): array {
            $ref = &$data;
            foreach (explode('.', $path) as $segment) {
                $ref = &$ref[$segment];
            }
            $ref = $value;

            return $data;
        };

        yield 'unknown term code' => [$set($full, 'terms.kind', ['hotel', 'palace']), '/terms/kind/1: "palace" is not an allowed value'];
        yield 'unknown main kind' => [$set($full, 'main_kind', 'palace'), '/main_kind: "palace" is not an allowed value'];
        yield 'four further kinds' => [$set($full, 'terms.kind', ['hotel', 'restaurant', 'villa', 'winery']), '/terms/kind:'];
        yield 'apero location as text' => [$set($full, 'apero_location', 'yes'), '/apero_location:'];
        yield 'a building group, removed in #59' => [$set($full, 'terms.building', ['castle']), '/terms: Unknown properties: building'];
        yield 'a main building, removed in #59' => [$set($full, 'main_terms.building', 'castle'), '/main_terms: Unknown properties: building'];
        yield 'unknown package' => [$set($full, 'package', 'gold'), '/package: "gold" is not an allowed value'];
        yield 'a tier as the package' => [$set($full, 'package', 'top_premium'), '/package: "top_premium" is not an allowed value'];
        yield 'a package without a value' => [$set($full, 'package', null), '/package:'];
        yield 'unknown award' => [$set($full, 'award', 'premium'), '/award: "premium" is not an allowed value'];
        yield 'an award without a value' => [$set($full, 'award', null), '/award:'];
        yield 'a tier, removed in #65' => [$set($full, 'tier', 'premium'), '/: Unknown properties: tier'];
        yield 'extra property' => [$set($full, 'slug', 'schloss'), '/: Unknown properties: slug'];
        yield 'unquoted zip' => [$set($full, 'address.zip', 8001), '/address/zip:'];
        yield 'bad phone' => [$set($full, 'contact.phone', '044 123 45 67'), '/contact/phone:'];
        yield 'missing de translation' => [$set($full, 'translations', ['fr' => ['summary' => 'Court.']]), '/translations:'];
        yield 'empty seating entry' => [$set($full, 'rooms.0.seating', ['banquet' => []]), '/rooms/0/seating/banquet:'];
        yield 'gif photo' => [$set($full, 'photos.0.file', 'a.gif'), '/photos/0/file:'];
        yield 'photo in a sub folder' => [$set($full, 'photos.0.file', 'sub/a.jpg'), '/photos/0/file:'];
        yield 'unknown price level' => [$set($full, 'price_level', 'cheap'), '/price_level: "cheap" is not an allowed value'];
        yield 'curfew at 24:00' => [$set($full, 'party.curfew_at', '24:00'), '/party/curfew_at:'];
        yield 'curfew without a leading zero' => [$set($full, 'party.curfew_at', '2:00'), '/party/curfew_at:'];
        yield 'instagram over http' => [$set($full, 'contact.instagram', 'http://www.instagram.com/beispiel'), '/contact/instagram:'];
        yield 'unknown party value' => [$set($full, 'party.allowed', 'maybe'), '/party/allowed: "maybe" is not an allowed value'];
        yield 'ambience of 61 characters' => [$set($full, 'translations.de.ambience', str_repeat('a', 61)), '/translations/de/ambience:'];
        yield 'a rating, retired in #53' => [$set($full, 'rating', ['score' => 9.0, 'count' => 47]), '/: Unknown properties: rating'];
        yield 'faq, removed in #83' => [$set($full, 'faq', ['daylight' => true]), '/: Unknown properties: faq'];
        yield 'a seated capacity, removed in #83' => [$set($full, 'capacity.seated', 120), '/capacity: Unknown properties: seated'];
        yield 'opening hours, removed in #83' => [$set($full, 'translations.de.opening_hours', 'Mai bis Oktober'), '/translations/de: Unknown properties: opening_hours'];
        yield 'a capacity note, removed in #83' => [$set($full, 'translations.de.capacity_note', '120 Plätze.'), '/translations/de: Unknown properties: capacity_note'];
        yield 'a suitable_for group, removed in #83' => [$set($full, 'terms.suitable_for', ['wedding']), '/terms: Unknown properties: suitable_for'];
        yield 'a furniture group, removed in #83' => [$set($full, 'terms.furniture', ['chairs']), '/terms: Unknown properties: furniture'];
        yield 'a vendor group, removed in #83' => [$set($full, 'terms.vendor', ['dj']), '/terms: Unknown properties: vendor'];
        yield 'a main suitable_for, removed in #83' => [$set($full, 'main_terms.suitable_for', 'wedding'), '/main_terms: Unknown properties: suitable_for'];
        yield 'a room capacity, removed in #83' => [$set($full, 'rooms.0.capacity', ['min' => 20, 'max' => 120]), '/rooms/0: Unknown properties: capacity'];
        yield 'a room height, removed in #83' => [$set($full, 'rooms.0.height_m', 6.5), '/rooms/0: Unknown properties: height_m'];
        yield 'a floor material, removed in #83' => [$set($full, 'rooms.0.floor_material', 'parquet'), '/rooms/0: Unknown properties: floor_material'];
        yield 'seminar seating, removed in #83' => [$set($full, 'rooms.0.seating', ['seminar' => ['max' => 80]]), '/rooms/0/seating:'];
        yield 'concert seating, removed in #83' => [$set($full, 'rooms.0.seating', ['concert' => ['max' => 80]]), '/rooms/0/seating:'];
        yield 'an apéro minimum, removed in #83' => [$set($full, 'rooms.0.seating.apero', ['min' => 20, 'max' => 150]), '/rooms/0/seating/apero: Unknown properties: min'];
        foreach ([
            'infrastructure' => ['shower', 'heating_ventilation', 'kitchen', 'backstage_rooms', 'lectern'],
            'technology' => ['interpreting_system', 'tv_screens'],
            'surroundings' => ['spa_wellness', 'golf', 'barbecue'],
            'amenity' => ['parking_area', 'own_kitchen', 'catering_available', 'external_caterers'],
            'dining' => ['anything_possible'],
            'language' => ['es', 'pt', 'nl', 'cs', 'ru', 'hu', 'ro'],
        ] as $group => $codes) {
            foreach ($codes as $code) {
                yield \sprintf('%s.%s, removed in #83', $group, $code) => [$set($full, 'terms.'.$group, [$code]), \sprintf('/terms/%s/0: "%s" is not an allowed value', $group, $code)];
            }
        }
        yield 'an ideal range from 0 (#90)' => [$set($full, 'capacity.ideal_min', 0), '/capacity/ideal_min:'];
        yield 'an ideal range from 50001' => [$set($full, 'capacity.ideal_min', 50001), '/capacity/ideal_min:'];
        yield 'an ideal range in quotes' => [$set($full, 'capacity.ideal_min', '60'), '/capacity/ideal_min:'];
        yield 'an unknown salutation (#96)' => [$set($full, 'contact.salutation', 'dr'), '/contact/salutation:'];
        yield 'a hosts photo in a sub-folder' => [$set($full, 'contact.hosts_photo', 'a/b.jpg'), '/contact/hosts_photo:'];
        yield 'a hosts photo of another type' => [$set($full, 'contact.hosts_photo', 'gastgeber.gif'), '/contact/hosts_photo:'];
        yield 'a custom kind above 60' => [$set($full, 'translations.de.custom_kind', str_repeat('a', 61)), '/translations/de/custom_kind:'];
        yield 'an empty custom kind' => [$set($full, 'translations.de.custom_kind', ''), '/translations/de/custom_kind:'];
        yield 'further languages above 120' => [$set($full, 'translations.de.languages_other', str_repeat('a', 121)), '/translations/de/languages_other:'];
        yield 'two usages, one since #83' => [$set($full, 'terms.usage', ['exclusive', 'multiple_weddings']), '/terms/usage:'];
        yield 'a summary of 161 characters, 160 since #83' => [$set($full, 'translations.de.summary', str_repeat('a', 161)), '/translations/de/summary:'];
        yield 'unknown catering' => [$set($full, 'catering', 'allowed'), '/catering: "allowed" is not an allowed value'];
        yield 'catering without a value' => [$set($full, 'catering', null), '/catering:'];
        yield 'corkage in Rappen' => [$set($full, 'prices.corkage', 10000001), '/prices/corkage:'];
        yield 'corkage with decimals' => [$set($full, 'prices.corkage', 12.5), '/prices/corkage:'];
        yield 'no overnight room' => [$set($full, 'overnight.rooms', 0), '/overnight/rooms:'];
        yield 'too many overnight rooms' => [$set($full, 'overnight.rooms', 5001), '/overnight/rooms:'];
        yield 'no parking space' => [$set($full, 'parking.spaces', 0), '/parking/spaces:'];
        yield 'free parking as text' => [$set($full, 'parking.free', 'yes'), '/parking/free:'];
        yield 'unknown parking field' => [$set($full, 'parking.text', 'Vor dem Haus'), '/parking: Unknown properties: text'];
        yield 'room daylight as text' => [$set($full, 'rooms.0.daylight', 'ja'), '/rooms/0/daylight:'];
        $entry = ['question' => 'Frage?', 'answer' => 'Antwort.'];
        yield '21 faq entries' => [$set($full, 'faq_entries', array_fill(0, 21, $entry)), '/faq_entries:'];
        yield 'a faq entry without an answer' => [$set($full, 'faq_entries', [['question' => 'Frage?']]), '/faq_entries/0:'];
        yield 'an empty faq question' => [$set($full, 'faq_entries.0.question', ''), '/faq_entries/0/question:'];
        yield 'a faq question of 201 characters' => [$set($full, 'faq_entries.0.question', str_repeat('a', 201)), '/faq_entries/0/question:'];
        yield 'a faq answer of 1001 characters' => [$set($full, 'faq_entries.0.answer', str_repeat('a', 1001)), '/faq_entries/0/answer:'];
        yield 'an unknown faq entry field' => [$set($full, 'faq_entries.0.locale', 'de'), '/faq_entries/0: Unknown properties: locale'];
        yield 'reviews, retired in #53' => [$set($full, 'reviews', [['first_name' => 'Laura', 'role' => 'visitor_f', 'month' => '2025-06', 'text' => 'Schön.']]), '/: Unknown properties: reviews'];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('failures')]
    public function test_a_failure_names_its_pointer(array $data, string $expected): void
    {
        $errors = self::schema()->validate(self::object($data));

        self::assertNotSame([], $errors);
        self::assertNotEmpty(array_filter($errors, static fn (string $error): bool => str_starts_with($error, $expected)), implode("\n", $errors));
    }

    public function test_one_failing_field_does_not_report_its_valid_siblings_as_unknown(): void
    {
        $data = self::full();
        $data['terms']['kind'] = ['palace'];

        $errors = self::schema()->validate(self::object($data));

        self::assertSame(['/terms/kind/0: "palace" is not an allowed value'], $errors);
    }

    public function test_several_failures_come_back_together(): void
    {
        $data = self::full();
        $data['package'] = 'gold';
        $data['address']['zip'] = '80';
        $data['geo']['lat'] = 1.0;

        self::assertGreaterThanOrEqual(3, \count(self::schema()->validate(self::object($data))));
    }

    public function test_a_summary_of_160_characters_is_valid(): void
    {
        $data = self::full();
        $data['translations']['de']['summary'] = str_repeat('a', 160);

        self::assertSame([], self::schema()->validate(self::object($data)));
    }

    public function test_a_venue_needs_only_the_required_fields(): void
    {
        $errors = self::schema()->validate(self::object([
            'name' => 'Gasthaus Beispiel',
            'capacity' => ['max' => 80],
            'translations' => ['de' => ['summary' => 'Kurz.']],
        ]));

        self::assertSame([], $errors);
    }

    public function test_geo_needs_both_coordinates(): void
    {
        $data = self::full();
        unset($data['geo']['lng']);

        self::assertNotSame([], self::schema()->validate(self::object($data)));
    }

    public function test_an_unknown_canton_is_rejected(): void
    {
        $data = self::full();
        $data['address'] = ['canton' => 'xx'];

        self::assertSame(['/address/canton: "xx" is not an allowed value'], self::schema()->validate(self::object($data)));
    }

    public static function schema(): ContentSchema
    {
        return new ContentSchema(\dirname(__DIR__, 3));
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function object(array $data): \stdClass
    {
        $object = json_decode(json_encode($data, \JSON_THROW_ON_ERROR), flags: \JSON_THROW_ON_ERROR);
        \assert($object instanceof \stdClass);

        return $object;
    }
}
