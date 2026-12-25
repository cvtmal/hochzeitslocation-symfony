<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crm;

use App\Crm\EventlokaleVenueMapper;
use App\Crm\Exception\UnusableEventlokaleVenue;
use App\Crm\ReadModel\ZipTown;
use App\Crm\ValueObject\EventlokaleListing;
use App\Tests\Support\Crm\EventlokalePayloads;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\IdentityTranslator;

/**
 * The crawl-to-listing mapping on invented payloads: the kind table, the town rule, and what is dropped
 * or refused. The kind's German label is the catalogue's; here the translator answers the key.
 */
final class EventlokaleVenueMapperTest extends TestCase
{
    private const array BUILDINGS = [
        1 => 'Schloss', 2 => 'Bauernhof, Scheune', 3 => 'Eventlocation', 4 => 'Hochzeitslocation', 5 => 'Restaurant',
        6 => 'Museum', 7 => 'Hotel, Seminarhotel', 8 => 'Eventhalle', 9 => 'Brauerei, Weingut', 10 => 'Fahrbare Location',
    ];
    private const array LOCATIONS = [11 => 'Am See', 12 => 'In der Stadt', 13 => 'Auf dem Land'];

    public function test_a_venue_becomes_a_listing_of_facts_only(): void
    {
        $listing = $this->map(['main_building_type_name' => 'Schloss', 'all_taxonomies_ids' => '1,2,11,12', 'main_location_name' => 'In der Stadt']);

        self::assertSame('Testschloss Musterberg am See 7', $listing->name);
        self::assertSame('testschloss-musterberg-am-see-7-el7', $listing->key);
        self::assertSame('castle', $listing->mainKind);
        self::assertSame(['farm_barn'], $listing->furtherKinds);
        self::assertSame([10, 150], [$listing->capacityMin, $listing->capacityMax]);
        self::assertSame(['Musterweg 7a', '8001', 'Zürich', 'zh'], [$listing->street, $listing->zip, $listing->town, $listing->cantonCode]);
        self::assertSame([47.0, 8.0], [$listing->lat, $listing->lng]);
        self::assertSame(['+41440000000', 'info@example.test', 'https://www.example.test'], [$listing->phone, $listing->inquiryEmail, $listing->website]);
        self::assertSame(['city', 'lake'], $listing->settings);
        self::assertSame('city', $listing->mainSetting);
        self::assertSame('term.kind.castle in Zürich für Hochzeiten bis 150 Gäste.', $listing->summary);
        self::assertSame([], $listing->notes);
    }

    /**
     * @param list<string> $further
     */
    #[DataProvider('kinds')]
    public function test_the_kind_table(?string $mainType, string $ids, string $main, array $further): void
    {
        $listing = $this->map(['main_building_type_name' => $mainType, 'all_taxonomies_ids' => $ids]);

        self::assertSame([$main, $further], [$listing->mainKind, $listing->furtherKinds]);
    }

    /**
     * @return iterable<string, array{?string, string, string, list<string>}>
     */
    public static function kinds(): iterable
    {
        yield 'a named type' => ['Restaurant', '5', 'restaurant', []];
        yield 'a type outside the table is special' => ['Museum', '6', 'special', []];
        yield 'a generic type takes the first specific one' => ['Eventlocation', '3,6,7,5', 'hotel', ['restaurant']];
        yield 'a generic type alone is a hall' => ['Hochzeitslocation', '4,3', 'hall', []];
        yield 'no main type is treated as generic' => [null, '9', 'winery', []];
        yield 'further kinds: never the main one, never special, never generic' => ['Schloss', '1,3,6,2,5', 'castle', ['farm_barn', 'restaurant']];
        yield 'further kinds: at most three, each once' => ['Schloss', '2,5,7,8,9,5', 'castle', ['farm_barn', 'restaurant', 'hotel']];
        yield 'two types of one kind' => ['Eventhalle', '8,5', 'hall', ['restaurant']];
    }

    public function test_a_mobile_location_is_unusable(): void
    {
        $this->expectExceptionObject(UnusableEventlokaleVenue::skippedKind());

        $this->map(['main_building_type_name' => 'Fahrbare Location']);
    }

    public function test_capacity_zero_is_unusable_and_a_minimum_above_the_maximum_is_left_out(): void
    {
        self::assertNull($this->map(['min_capacity' => 0])->capacityMin);
        self::assertNull($this->map(['min_capacity' => 200])->capacityMin);

        $this->expectExceptionObject(UnusableEventlokaleVenue::noCapacity());
        $this->map(['max_capacity' => 0]);
    }

    public function test_the_town_is_the_exact_one_else_the_only_one_of_the_zip(): void
    {
        $zuerich = new ZipTown('Zürich', 'zuerich', 'zh');
        $other = new ZipTown('Anderswil', 'anderswil', 'zh');

        self::assertSame('Zürich', $this->map(place: ['Zuerich', 'zuerich'], zipTowns: [$other, $zuerich])->town);

        $fromZip = $this->map(place: ['Zürich Altstadt', 'zuerich altstadt'], zipTowns: [$zuerich]);
        self::assertSame('Zürich', $fromZip->town);
        self::assertSame([EventlokaleVenueMapper::NOTE_TOWN_FROM_ZIP], $fromZip->notes);
    }

    public function test_an_unknown_zip_is_unusable(): void
    {
        $this->expectExceptionObject(UnusableEventlokaleVenue::unknownZip());

        $this->map(zipTowns: []);
    }

    public function test_a_place_that_names_none_of_several_towns_is_unusable(): void
    {
        $this->expectExceptionObject(UnusableEventlokaleVenue::ambiguousTown());

        $this->map(place: ['Irgendwo', 'irgendwo'], zipTowns: [new ZipTown('Zürich', 'zuerich', 'zh'), new ZipTown('Anderswil', 'anderswil', 'zh')]);
    }

    public function test_a_missing_or_invalid_email_is_unusable(): void
    {
        $this->expectExceptionObject(UnusableEventlokaleVenue::noEmail());

        $this->map(detail: ['owner' => ['email' => 'keine adresse']]);
    }

    public function test_coordinates_outside_the_format_are_dropped_with_a_note(): void
    {
        $listing = $this->map(['lat' => '48.5000000', 'lng' => '8.0000000']);

        self::assertSame([null, null], [$listing->lat, $listing->lng]);
        self::assertSame([EventlokaleVenueMapper::NOTE_GEO_DROPPED], $listing->notes);
    }

    #[DataProvider('phones')]
    public function test_phone_numbers(string $cell, ?string $expected): void
    {
        $notes = [];

        self::assertSame($expected, EventlokaleVenueMapper::phone($cell, $notes));
        self::assertSame(null === $expected ? [EventlokaleVenueMapper::NOTE_PHONE_DROPPED] : [], $notes);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function phones(): iterable
    {
        yield 'national' => ['044 000 00 00', '+41440000000'];
        yield 'international' => ['+41 44 000 00 00', '+41440000000'];
        yield 'with (0)' => ['+41 (0)44 000 00 00', '+41440000000'];
        yield 'with 00' => ['0041 44 000 00 00', '+41440000000'];
        yield 'a slash after the area code' => ['044 / 000 00 00', '+41440000000'];
        yield 'two numbers' => ['044 000 00 00 / 079 000 00 00', '+41440000000'];
        yield 'a label in front' => ['Tel. +41 (0)44 000 00 00', '+41440000000'];
        yield 'Liechtenstein' => ['+423 000 00 00', '+4230000000'];
        yield 'too short' => ['+41 44 000', null];
        yield 'another country' => ['+49 30 000000', null];
    }

    #[DataProvider('websites')]
    public function test_websites(string $cell, ?string $expected): void
    {
        $notes = [];

        self::assertSame($expected, EventlokaleVenueMapper::website($cell, $notes));
        self::assertSame(null === $expected ? [EventlokaleVenueMapper::NOTE_WEBSITE_DROPPED] : [], $notes);
    }

    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function websites(): iterable
    {
        yield 'without a scheme' => ['www.example.test', 'https://www.example.test'];
        yield 'with a scheme' => ['http://example.test/hochzeit', 'http://example.test/hochzeit'];
        yield 'an umlaut domain' => ['https://www.müsterli.example', 'https://www.xn--msterli-n2a.example'];
        yield 'no host' => ['siehe Flyer', null];
        yield 'two schemes' => ['http://https://example.test', null];
    }

    public function test_keys_stay_inside_the_limit_and_mark_the_batch(): void
    {
        $key = EventlokaleVenueMapper::key(str_repeat('Sehr langer Name ', 12), 12345);

        self::assertSame(100, \strlen($key));
        self::assertStringEndsWith('-el12345', $key);
        self::assertTrue(EventlokaleVenueMapper::isBatchKey($key));
        self::assertFalse(EventlokaleVenueMapper::isBatchKey('schloss-beispiel-1a2b3c4d'));
        self::assertFalse(EventlokaleVenueMapper::isBatchKey(null));
        self::assertSame('venue-el5', EventlokaleVenueMapper::key('???', 5));
    }

    /**
     * @param array<string, mixed>             $item
     * @param array<string, mixed>             $detail
     * @param array{0: string, 1: string}|null $place
     * @param list<ZipTown>|null               $zipTowns
     */
    private function map(array $item = [], array $detail = [], ?array $place = ['Zürich', 'zuerich'], ?array $zipTowns = null): EventlokaleListing
    {
        $item = EventlokalePayloads::listItem(7, ['zip' => '8001', 'place' => 'Zürich', 'main_building_type_name' => 'Schloss', 'all_taxonomies_ids' => '1', ...$item]);

        return (new EventlokaleVenueMapper(new IdentityTranslator()))->map(
            7,
            $item,
            EventlokalePayloads::detail(7, array_replace_recursive(['owner' => ['phone' => '044 000 00 00']], $detail)),
            self::BUILDINGS,
            self::LOCATIONS,
            $place,
            $zipTowns ?? [new ZipTown('Zürich', 'zuerich', 'zh')],
        );
    }
}
