<?php

declare(strict_types=1);

namespace App\Tests\Unit\Venues;

use App\Shared\Translation\EnabledLocale;
use App\Tests\Support\Content\ContentFolder;
use App\Tests\Support\Media\TestImages;
use App\Venues\ContentReader;
use App\Venues\Exception\InvalidContent;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Content\FaqEntryContent;
use App\Venues\ValueObject\Content\PartnerContent;
use App\Venues\ValueObject\Content\VenueContent;
use App\Venues\ValueObject\Content\WeddingPackageContent;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\TestCase;

/**
 * ContentReader against fictional folders built at runtime.
 */
final class ContentReaderTest extends TestCase
{
    private ContentFolder $content;
    private ContentReader $reader;

    protected function setUp(): void
    {
        $this->content = new ContentFolder(\dirname(__DIR__, 3).'/var/test-content-reader-'.uniqid());
        $this->reader = new ContentReader(ContentSchemaTest::schema(), new EnabledLocale(['de'], 'de'));
    }

    protected function tearDown(): void
    {
        $this->content->removeAll();
    }

    public function test_a_complete_folder_is_read_with_normalised_values(): void
    {
        $full = ContentSchemaTest::full();
        unset($full['photos'], $full['rooms'], $full['documents']);
        $this->content->venue('schloss-beispiel', $full);
        $this->content->edit('schloss-beispiel', static function (array $data): array {
            $data['rooms'] = [['key' => 'rittersaal', 'translations' => ['de' => ['name' => 'Rittersaal']], 'daylight' => true, 'seating' => ['apero' => ['max' => 150]]]];

            return $data;
        });
        $this->content->file('schloss-beispiel', 'hosts/gastgeber.jpg', TestImages::jpeg(400, 400));
        $this->content->photo('schloss-beispiel', 'aussen.JPEG', alt: ['de' => 'Aussen']);
        $this->content->photo('schloss-beispiel', 'saal.png', 'rittersaal', TestImages::transparentPng(40, 20));
        $this->content->document('schloss-beispiel', 'preisliste.pdf');

        $venue = $this->reader->read($this->content->folder('schloss-beispiel'));

        self::assertSame('schloss-beispiel', $venue->key);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $venue->contentHash);
        self::assertSame([Package::Premium, Award::Empfehlung], [$venue->package, $venue->award]);
        self::assertSame([VenueStatus::Published, 180, 20], [$venue->status, $venue->capacityMax, $venue->capacityMin]);
        self::assertSame(['8001', 'Zürich', 'zh'], [$venue->zip, $venue->townName, $venue->cantonCode]);
        self::assertSame(['0.9', 'Bahnhof Beispiel', '3.2', 'A1', '12.0', null], [$venue->stationKm, $venue->stationName, $venue->highwayKm, $venue->highwayName, $venue->airportKm, $venue->airportName]);
        self::assertSame([Catering::InHouseOrOwn, 1500, 12, 40, true], [$venue->catering, $venue->corkageRappen, $venue->overnightRooms, $venue->parkingSpaces, $venue->parkingFree]);
        self::assertSame([VenueKind::Castle, true], [$venue->mainKind, $venue->aperoLocation]);
        self::assertSame(['hotel', 'restaurant'], $venue->terms['kind']);
        self::assertSame(['romantic'], $venue->terms['style']);
        self::assertSame(['setting' => 'lake'], $venue->mainTerms);
        self::assertSame(['summary' => 'Kurz.', 'description' => 'Lang.', 'metaDescription' => 'Meta.', 'parkingText' => 'Parkplätze.', 'ambience' => 'Romantisch am See', 'partyNote' => 'Musik bis 2 Uhr.', 'region' => null, 'answerUnique' => null, 'answerPhotoSpot' => null, 'answerTip' => null, 'offer' => null, 'customKind' => null, 'statesCustomKind' => false, 'languagesOther' => 'Rätoromanisch', 'statesLanguagesOther' => true], $venue->translations['de']);
        self::assertSame([PriceLevel::Medium, 180], [$venue->priceLevel, $venue->capacityStanding]);
        self::assertSame([PartyAllowed::Limited, true, '02:00'], [$venue->party, $venue->hasCurfew, $venue->curfewAt?->format('H:i')]);
        self::assertSame('https://www.instagram.com/schloss.beispiel', $venue->instagram);
        self::assertSame(['de', 'gsw'], $venue->terms['language']);
        self::assertCount(1, $venue->photos);
        self::assertSame(['aussen.JPEG', 'jpg', ['de' => 'Aussen']], [$venue->photos[0]->file, $venue->photos[0]->extension, $venue->photos[0]->alt]);
        self::assertSame(hash_file('sha256', $this->content->folder('schloss-beispiel').'/photos/aussen.JPEG'), $venue->photos[0]->sha256);
        self::assertSame(['rittersaal', true, ['apero' => ['min' => null, 'max' => 150]]], [$venue->rooms[0]->key, $venue->rooms[0]->daylight, $venue->rooms[0]->seating]);
        self::assertSame('png', $venue->rooms[0]->photos[0]->extension);
        self::assertSame(['preisliste.pdf', ['de' => 'Preisliste']], [$venue->documents[0]->file, $venue->documents[0]->title]);
        self::assertGreaterThan(100, $venue->documents[0]->sizeBytes);
    }

    public function test_prices_video_lists_and_answers_are_read_in_rappen_and_canonical(): void
    {
        $this->content->venue('a-venue', [
            'price_level' => 'exclusive',
            'prices' => ['room_rent_from' => 1500, 'room_rent_to' => 3500, 'menu_from' => 135, 'minimum_spend' => 8000],
            'video' => 'https://youtu.be/dQw4w9WgXcQ',
            'wedding_packages' => [
                ['title' => 'Hochzeit', 'price' => 145, 'price_unit' => 'per_guest', 'content' => 'Apéro, Menü, Wein.', 'min_guests' => 40],
                ['title' => 'Apéro', 'price' => 2500, 'price_unit' => 'flat'],
            ],
            'partners' => [
                ['category' => 'photography', 'name' => 'Foto Beispiel', 'website' => 'https://example.ch'],
                ['category' => 'dj', 'name' => 'DJ Fiktiv'],
            ],
            'translations' => ['de' => ['answer_unique' => 'Der Blick über den See.', 'answer_tip' => 'Früh reservieren.']],
        ]);

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame([150_000, 350_000, 13_500, 800_000], [$venue->roomRentFromRappen, $venue->roomRentToRappen, $venue->menuFromRappen, $venue->minimumSpendRappen]);
        self::assertSame(PriceLevel::Exclusive, $venue->priceLevel, 'The reader keeps the hand-set level; the entity derives it from the menu price.');
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $venue->videoUrl);
        self::assertEquals([
            new WeddingPackageContent('Hochzeit', 14_500, PriceUnit::PerGuest, 'Apéro, Menü, Wein.', 40),
            new WeddingPackageContent('Apéro', 250_000, PriceUnit::Flat, null, null),
        ], $venue->weddingPackages);
        self::assertEquals([
            new PartnerContent(PartnerCategory::Photography, 'Foto Beispiel', 'https://example.ch'),
            new PartnerContent(PartnerCategory::Dj, 'DJ Fiktiv', null),
        ], $venue->partners);
        self::assertSame(
            ['Der Blick über den See.', null, 'Früh reservieren.'],
            [$venue->translations['de']['answerUnique'], $venue->translations['de']['answerPhotoSpot'], $venue->translations['de']['answerTip']],
        );
    }

    public function test_a_folder_without_prices_and_lists_reads_them_empty(): void
    {
        $this->content->venue('a-venue');

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame([null, null, null, null, null], [$venue->roomRentFromRappen, $venue->roomRentToRappen, $venue->menuFromRappen, $venue->minimumSpendRappen, $venue->videoUrl]);
        self::assertSame([[], [], []], [$venue->weddingPackages, $venue->partners, $venue->faqEntries]);
    }

    public function test_the_own_faq_entries_are_read_in_order_as_written(): void
    {
        $this->content->venue('a-venue', ['faq_entries' => [
            ['question' => 'Dürfen Hunde mit?', 'answer' => "Ja, an der Leine.\nIm Saal nicht."],
            ['question' => 'Gibt es Parkplätze?', 'answer' => '40 vor dem Haus.'],
        ]]);

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertEquals([
            new FaqEntryContent('Dürfen Hunde mit?', "Ja, an der Leine.\nIm Saal nicht."),
            new FaqEntryContent('Gibt es Parkplätze?', '40 vor dem Haus.'),
        ], $venue->faqEntries);
    }

    public function test_the_ausstattung_fields_are_read(): void
    {
        $this->content->venue('a-venue', [
            'prices' => ['external_caterer_fee' => 500],
            'party' => ['has_curfew' => true, 'curfew_at' => '01:00', 'curfew_extendable' => false],
            'overnight' => ['hotel_nearby_km' => 1.5],
            'billing' => ['legal_name' => 'Gasthaus Beispiel AG', 'address' => "Gasthaus Beispiel AG\nSeestrasse 1\n8001 Zürich"],
            'offer' => ['from' => '2027-01-01', 'until' => '2027-03-31'],
            'terms' => [
                'table_shape' => ['round_tables', 'long_table'], 'rules' => ['candles'], 'service' => ['coordinator'],
                'ceremony' => ['free_ceremony_outdoor'], 'amenity' => ['dogs_allowed'],
            ],
            'translations' => ['de' => ['offer' => 'Im Winter 10 % Rabatt.']],
        ]);

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame([50_000, false, '1.5'], [$venue->externalCatererFeeRappen, $venue->curfewExtendable, $venue->hotelNearbyKm]);
        self::assertSame(['Gasthaus Beispiel AG', "Gasthaus Beispiel AG\nSeestrasse 1\n8001 Zürich"], [$venue->legalName, $venue->billingAddress]);
        self::assertSame(['2027-01-01', '2027-03-31'], [$venue->offerFrom?->format('Y-m-d'), $venue->offerUntil?->format('Y-m-d')]);
        self::assertSame('00:00:00', $venue->offerFrom?->format('H:i:s'));
        self::assertSame('Im Winter 10 % Rabatt.', $venue->translations['de']['offer']);
        self::assertSame([['round_tables', 'long_table'], ['candles'], ['coordinator']], [$venue->terms['table_shape'], $venue->terms['rules'], $venue->terms['service']]);
        self::assertSame([['free_ceremony_outdoor'], ['dogs_allowed']], [$venue->terms['ceremony'], $venue->terms['amenity']]);
    }

    public function test_a_folder_without_the_ausstattung_fields_reads_them_null(): void
    {
        $this->content->venue('a-venue', ['offer' => ['until' => '2027-03-31']]);

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame([null, null, null, null, null, null], [$venue->externalCatererFeeRappen, $venue->curfewExtendable, $venue->hotelNearbyKm, $venue->legalName, $venue->billingAddress, $venue->offerFrom]);
        self::assertSame('2027-03-31', $venue->offerUntil?->format('Y-m-d'), 'One end of the period alone is open on the other.');
        self::assertNull($venue->translations['de']['offer']);
    }

    public function test_defaults_for_status(): void
    {
        $this->content->venue('a-venue');

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame(VenueStatus::Published, $venue->status);
        self::assertSame([VenueKind::Restaurant, false], [$venue->mainKind, $venue->aperoLocation]);
        self::assertSame([], $venue->photos);
    }

    public function test_a_folder_without_package_and_award_reads_them_as_absent(): void
    {
        $this->content->venue('a-venue');

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame([null, null], [$venue->package, $venue->award]);
    }

    public function test_package_and_award_are_read_each_on_its_own(): void
    {
        $this->content->venue('a-venue', ['package' => 'standard']);
        $this->content->venue('b-venue', ['award' => 'beliebte_location']);

        $withPackage = $this->reader->read($this->content->folder('a-venue'));
        $withAward = $this->reader->read($this->content->folder('b-venue'));

        self::assertSame([Package::Standard, null], [$withPackage->package, $withPackage->award]);
        self::assertSame([null, Award::BeliebteLocation], [$withAward->package, $withAward->award]);
    }

    public function test_an_unpublished_folder_needs_no_main_kind(): void
    {
        $this->content->venue('a-venue', ['main_kind' => null, 'status' => 'unpublished']);

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame([VenueStatus::Unpublished, null], [$venue->status, $venue->mainKind]);
    }

    public function test_a_folder_with_only_a_canton_is_read(): void
    {
        $this->content->venue('a-venue', ['address' => ['street' => null, 'zip' => null, 'town' => null, 'canton' => 'be'], 'geo' => null]);

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame([null, null, null, 'be', null, null], [$venue->street, $venue->zip, $venue->townName, $venue->cantonCode, $venue->lat, $venue->lng]);
    }

    public function test_a_folder_with_no_address_and_a_region_is_read(): void
    {
        $this->content->venue('a-venue', ['address' => null, 'geo' => null, 'translations' => ['de' => ['region' => 'Schweizweit']]]);

        $venue = $this->reader->read($this->content->folder('a-venue'));

        self::assertSame([null, null, null, null, null], [$venue->zip, $venue->townName, $venue->cantonCode, $venue->lat, $venue->lng]);
        self::assertSame('Schweizweit', $venue->translations['de']['region']);
    }

    public function test_the_hash_is_stable_and_follows_the_files(): void
    {
        $this->content->venue('a-venue')->photo('a-venue', 'a.jpg');
        $folder = $this->content->folder('a-venue');
        $first = $this->reader->read($folder);

        self::assertSame($first->contentHash, $this->reader->read($folder)->contentHash);

        $this->content->file('a-venue', 'photos/a.jpg', TestImages::uniformJpeg(80, 40, 10, 20, 30));
        $changed = $this->reader->read($folder);
        self::assertNotSame($first->contentHash, $changed->contentHash);
        self::assertNotSame($first->photos[0]->sha256, $changed->photos[0]->sha256);

        rename($folder.'/photos/a.jpg', $folder.'/photos/b.jpg');
        $this->content->change('a-venue', ['photos' => [['file' => 'b.jpg']]]);
        $renamed = $this->reader->read($folder);
        self::assertNotSame($changed->contentHash, $renamed->contentHash);
        self::assertSame($changed->photos[0]->sha256, $renamed->photos[0]->sha256);
    }

    public function test_key_order_in_the_yaml_does_not_change_the_hash(): void
    {
        $this->content->venue('a-venue');
        $hash = $this->reader->read($this->content->folder('a-venue'))->contentHash;

        $this->content->edit('a-venue', static fn (array $data): array => array_reverse($data, true));

        self::assertSame($hash, $this->reader->read($this->content->folder('a-venue'))->contentHash);
    }

    public function test_keys_are_sorted_and_files_are_warned_about(): void
    {
        $this->content->venue('b-venue')->venue('a-venue')->venue('a-venue-2');
        TestImages::write($this->content->path().'/venues', 'notes.txt', 'x');
        TestImages::write($this->content->path().'/venues/.hidden', 'x', 'x');

        $keys = $this->reader->keys($this->content->path());

        self::assertSame(['a-venue', 'a-venue-2', 'b-venue'], $keys['keys']);
        self::assertSame(['venues/notes.txt is a file, not a venue folder; ignored'], $keys['warnings']);
    }

    /**
     * @return iterable<string, array{callable(ContentFolder): string, string}>
     */
    public static function invalidFolders(): iterable
    {
        yield 'invalid folder name' => [static function (ContentFolder $c): string {
            $c->venue('Bad_Name');

            return 'Bad_Name';
        }, 'invalid folder name "Bad_Name"'];
        yield 'missing venue.yaml' => [static function (ContentFolder $c): string {
            $c->file('a-venue', 'photos/a.jpg', TestImages::jpeg(10, 10));

            return 'a-venue';
        }, 'venue.yaml is missing'];
        yield 'YAML syntax error' => [static function (ContentFolder $c): string {
            $c->rawYaml('a-venue', "name: [unclosed\n");

            return 'a-venue';
        }, 'venue.yaml: '];
        yield 'not a mapping' => [static function (ContentFolder $c): string {
            $c->rawYaml('a-venue', "- a\n- b\n");

            return 'a-venue';
        }, 'must be a mapping'];
        yield 'a tier, removed in #65' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['tier' => 'premium']);

            return 'a-venue';
        }, '/: Unknown properties: tier'];
        yield 'an award without a value' => [static function (ContentFolder $c): string {
            $c->rawYaml('a-venue', "name: Gasthaus Beispiel\naward: null\ncapacity: {max: 120}\ntranslations: {de: {summary: Kurz.}}\nstatus: unpublished\n");

            return 'a-venue';
        }, '/award:'];
        yield 'min above max' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['capacity' => ['min' => 200, 'max' => 100]]);

            return 'a-venue';
        }, '/capacity: min (200) is greater than max (100)'];
        yield 'ideal range without an end' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->edit('a-venue', static fn (array $venue): array => ['capacity' => ['max' => 150, 'ideal_min' => 60]] + $venue);

            return 'a-venue';
        }, '/capacity: ideal_min and ideal_max come together'];
        yield 'ideal range with one null' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->edit('a-venue', static fn (array $venue): array => ['capacity' => ['max' => 150, 'ideal_min' => 60, 'ideal_max' => null]] + $venue);

            return 'a-venue';
        }, '/capacity: ideal_min and ideal_max come together'];
        yield 'one ideal key, null' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->edit('a-venue', static fn (array $venue): array => ['capacity' => ['max' => 150, 'ideal_max' => null]] + $venue);

            return 'a-venue';
        }, '/capacity: ideal_min and ideal_max come together'];
        yield 'ideal range 100 to 90' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->edit('a-venue', static fn (array $venue): array => ['capacity' => ['max' => 150, 'ideal_min' => 100, 'ideal_max' => 90]] + $venue);

            return 'a-venue';
        }, '/capacity: ideal_min (100) is greater than ideal_max (90)'];
        yield 'ideal range below min' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->edit('a-venue', static fn (array $venue): array => ['capacity' => ['min' => 30, 'max' => 150, 'ideal_min' => 10, 'ideal_max' => 90]] + $venue);

            return 'a-venue';
        }, '/capacity: ideal_min (10) is lower than min (30)'];
        yield 'ideal range above max' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->edit('a-venue', static fn (array $venue): array => ['capacity' => ['max' => 150, 'ideal_min' => 60, 'ideal_max' => 200]] + $venue);

            return 'a-venue';
        }, '/capacity: ideal_max (200) is greater than max (150)'];
        yield 'seating min above max' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['rooms' => [['key' => 'saal', 'translations' => ['de' => ['name' => 'Saal']], 'seating' => ['banquet' => ['min' => 90, 'max' => 10]]]]]);

            return 'a-venue';
        }, '/rooms/0/seating/banquet: min (90) is greater than max (10)'];
        yield 'main term not listed' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['terms' => ['setting' => ['lake']], 'main_terms' => ['setting' => 'city']]);

            return 'a-venue';
        }, '/main_terms/setting: "city" is not listed under terms.setting'];
        yield 'published without a main kind' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['main_kind' => null]);

            return 'a-venue';
        }, '/main_kind: a published venue needs a main kind'];
        yield 'published by status without a main kind' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['main_kind' => null, 'status' => 'published']);

            return 'a-venue';
        }, '/main_kind: a published venue needs a main kind'];
        yield 'main kind among the further kinds' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['main_kind' => 'castle', 'terms' => ['kind' => ['hotel', 'castle']]]);

            return 'a-venue';
        }, '/terms/kind: "castle" is the main kind, list only further kinds'];
        yield 'a custom kind of another main kind' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['main_kind' => 'castle', 'translations' => ['de' => ['custom_kind' => 'Zirkuszelt']]]);

            return 'a-venue';
        }, '/translations/de/custom_kind: only with main_kind special'];
        yield 'a custom kind without a main kind' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['main_kind' => null, 'status' => 'unpublished', 'translations' => ['de' => ['custom_kind' => 'Zirkuszelt']]]);

            return 'a-venue';
        }, '/translations/de/custom_kind: only with main_kind special'];
        yield 'missing hosts photo' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['contact' => ['hosts_photo' => 'fehlt.jpg']]);

            return 'a-venue';
        }, 'hosts/fehlt.jpg: the file is missing'];
        yield 'unlisted hosts photo' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->file('a-venue', 'hosts/extra.jpg', TestImages::jpeg(10, 10));

            return 'a-venue';
        }, 'hosts/extra.jpg: not listed in venue.yaml'];
        yield 'four further kinds' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['terms' => ['kind' => ['hotel', 'castle', 'villa', 'winery']]]);

            return 'a-venue';
        }, '/terms/kind:'];
        yield 'a building group' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['terms' => ['building' => ['castle']]]);

            return 'a-venue';
        }, '/terms: Unknown properties: building'];
        yield 'curfew time without has_curfew' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['party' => ['curfew_at' => '02:00']]);

            return 'a-venue';
        }, '/party/curfew_at: needs has_curfew: true'];
        yield 'curfew time with has_curfew false' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['party' => ['has_curfew' => false, 'curfew_at' => '02:00']]);

            return 'a-venue';
        }, '/party/curfew_at: needs has_curfew: true'];
        yield 'curfew extension without has_curfew' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['party' => ['curfew_extendable' => true]]);

            return 'a-venue';
        }, '/party/curfew_extendable: needs has_curfew: true'];
        yield 'no curfew extension with has_curfew false' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['party' => ['has_curfew' => false, 'curfew_extendable' => false]]);

            return 'a-venue';
        }, '/party/curfew_extendable: needs has_curfew: true'];
        yield 'offer ending before it starts' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['offer' => ['from' => '2027-04-01', 'until' => '2027-03-31']]);

            return 'a-venue';
        }, '/offer/until: before from'];
        yield 'offer day that does not exist' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['offer' => ['from' => '2027-02-30']]);

            return 'a-venue';
        }, '/offer/from: "2027-02-30" is not a date'];
        yield 'offer day in another shape' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['offer' => ['until' => '31.03.2027']]);

            return 'a-venue';
        }, '/offer/until:'];
        yield 'offer text above 160' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['translations' => ['de' => ['offer' => str_repeat('a', 161)]]]);

            return 'a-venue';
        }, '/translations/de/offer:'];
        yield 'hotel distance with two decimals' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['overnight' => ['hotel_nearby_km' => 1.25]]);

            return 'a-venue';
        }, '/overnight/hotel_nearby_km: 1.25 has more than 1 decimal'];
        yield 'external caterer fee above the cap' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['prices' => ['external_caterer_fee' => 10_000_001]]);

            return 'a-venue';
        }, '/prices/external_caterer_fee:'];
        yield 'billing name above 150' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['billing' => ['legal_name' => str_repeat('a', 151)]]);

            return 'a-venue';
        }, '/billing/legal_name:'];
        yield 'fr translation' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['translations' => ['fr' => ['summary' => 'Court.']]]);

            return 'a-venue';
        }, '/translations/fr: locale "fr" is not enabled'];
        yield 'too many decimals' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['distances' => ['station' => ['km' => 1.25]]]);

            return 'a-venue';
        }, '/distances/station/km: 1.25 has more than 1 decimal'];
        yield 'a room height, removed in #83' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['rooms' => [['key' => 'saal', 'translations' => ['de' => ['name' => 'Saal']], 'height_m' => 3.5]]]);

            return 'a-venue';
        }, '/rooms/0: Unknown properties: height_m'];
        yield 'faq, removed in #83' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['faq' => ['own_catering' => 'allowed']]);

            return 'a-venue';
        }, '/: Unknown properties: faq'];
        yield 'corkage without its tick' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['prices' => ['corkage' => 15]]);

            return 'a-venue';
        }, '/prices/corkage: needs corkage under terms.amenity'];
        yield 'overnight rooms without their tick' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['overnight' => ['rooms' => 12], 'terms' => ['amenity' => ['parking']]]);

            return 'a-venue';
        }, '/overnight/rooms: needs overnight under terms.amenity'];
        yield 'parking spaces without their tick' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['parking' => ['spaces' => 40]]);

            return 'a-venue';
        }, '/parking/spaces: needs parking under terms.amenity'];
        yield 'not free parking without its tick' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['parking' => ['free' => false], 'terms' => ['amenity' => ['corkage']]]);

            return 'a-venue';
        }, '/parking/free: needs parking under terms.amenity'];
        yield 'room key twice' => [static function (ContentFolder $c): string {
            $room = ['key' => 'saal', 'translations' => ['de' => ['name' => 'Saal']]];
            $c->venue('a-venue', ['rooms' => [$room, $room]]);

            return 'a-venue';
        }, '/rooms/1/key: room key "saal" is used twice'];
        yield 'missing file' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['photos' => [['file' => 'fehlt.jpg']]]);

            return 'a-venue';
        }, 'photos/fehlt.jpg: the file is missing'];
        yield 'unlisted file' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->file('a-venue', 'photos/extra.jpg', TestImages::jpeg(10, 10));

            return 'a-venue';
        }, 'photos/extra.jpg: not listed in venue.yaml'];
        yield 'orphan room folder' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->file('a-venue', 'rooms/keller/photos/a.jpg', TestImages::jpeg(10, 10));

            return 'a-venue';
        }, 'rooms/keller: no room with this key in venue.yaml'];
        yield 'duplicate photo' => [static function (ContentFolder $c): string {
            $c->venue('a-venue')->photo('a-venue', 'a.jpg')->photo('a-venue', 'b.jpg');

            return 'a-venue';
        }, 'photos/b.jpg: the same image as photos/a.jpg'];
        yield 'gif renamed to jpg' => [static function (ContentFolder $c): string {
            $gif = imagecreatetruecolor(4, 4);
            ob_start();
            imagegif($gif);
            $c->venue('a-venue')->photo('a-venue', 'a.jpg', bytes: (string) ob_get_clean());

            return 'a-venue';
        }, 'photos/a.jpg: not a JPEG, PNG or WebP image'];
        yield 'document not a PDF' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['documents' => [['file' => 'a.pdf', 'title' => ['de' => 'A']]]])->file('a-venue', 'documents/a.pdf', 'hello');

            return 'a-venue';
        }, 'documents/a.pdf: not a PDF'];
        yield 'zip without a town' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['address' => ['street' => null, 'town' => null]]);

            return 'a-venue';
        }, '/address: zip and town come together'];
        yield 'town without a zip' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['address' => ['street' => null, 'zip' => null]]);

            return 'a-venue';
        }, '/address: zip and town come together'];
        yield 'street without a town' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['address' => ['zip' => null, 'town' => null]]);

            return 'a-venue';
        }, '/address/street: needs zip and town'];
        yield 'video of another host' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['video' => 'https://example.com/v']);

            return 'a-venue';
        }, '/video: not a YouTube or Vimeo video link'];
        yield 'room rent to below from' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['prices' => ['room_rent_from' => 3000, 'room_rent_to' => 2000]]);

            return 'a-venue';
        }, '/prices/room_rent_to: lower than room_rent_from'];
        yield 'room rent to without from' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['prices' => ['room_rent_to' => 2000]]);

            return 'a-venue';
        }, '/prices/room_rent_to: needs room_rent_from'];
        yield 'blank package title' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['wedding_packages' => [['title' => '   ', 'price' => 95, 'price_unit' => 'per_guest']]]);

            return 'a-venue';
        }, '/wedding_packages/0/title: must not be blank'];
        yield 'price per guest above CHF 10000' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['wedding_packages' => [['title' => 'Apéro', 'price' => 10001, 'price_unit' => 'per_guest']]]);

            return 'a-venue';
        }, '/wedding_packages/0/price: a price per guest is at most 10000'];
        yield 'blank partner name' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['partners' => [['category' => 'dj', 'name' => ' ']]]);

            return 'a-venue';
        }, '/partners/0/name: must not be blank'];
        yield 'blank faq question' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['faq_entries' => [['question' => '  ', 'answer' => 'Ja.']]]);

            return 'a-venue';
        }, '/faq_entries/0/question: must not be blank'];
        yield 'blank faq answer' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['faq_entries' => [['question' => 'Frage?', 'answer' => 'Ja.'], ['question' => 'Noch eine?', 'answer' => "\n "]]]);

            return 'a-venue';
        }, '/faq_entries/1/answer: must not be blank'];
        yield 'unknown partner category' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', ['partners' => [['category' => 'bakery', 'name' => 'Konditorei Muster']]]);

            return 'a-venue';
        }, '/partners/0/category'];
        yield 'name without letters' => [static function (ContentFolder $c): string {
            $c->venue('a-venue', name: '…');

            return 'a-venue';
        }, '/name: the name gives an empty URL slug'];
    }

    /**
     * @param callable(ContentFolder): string $build
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('invalidFolders')]
    public function test_an_invalid_folder_fails_with_a_message(callable $build, string $expected): void
    {
        $key = $build($this->content);

        try {
            $this->reader->read($this->content->folder($key));
            self::fail('The folder should be invalid.');
        } catch (InvalidContent $exception) {
            self::assertSame($key, $exception->key());
            self::assertNotEmpty(array_filter($exception->messages(), static fn (string $m): bool => str_contains($m, $expected)), implode("\n", $exception->messages()));
        }
    }

    public function test_a_dot_file_is_ignored(): void
    {
        $this->content->venue('a-venue')->file('a-venue', 'photos/.DS_Store', 'x')->file('a-venue', 'documents/._a.pdf', 'x');

        self::assertSame('a-venue', $this->reader->read($this->content->folder('a-venue'))->key);
    }

    /** #90: set, null for both and no keys are three different things, and a null changes the hash. */
    public function test_an_ideal_range_is_set_cleared_or_not_stated(): void
    {
        $read = function (array $ideal): VenueContent {
            $this->content->venue('a-venue')->edit('a-venue', static fn (array $venue): array => ['capacity' => ['max' => 150] + $ideal] + $venue);

            return $this->reader->read($this->content->folder('a-venue'));
        };

        $set = $read(['ideal_min' => 60, 'ideal_max' => 90]);
        $cleared = $read(['ideal_min' => null, 'ideal_max' => null]);
        $absent = $read([]);

        self::assertSame([60, 90, true], [$set->capacityIdealMin, $set->capacityIdealMax, $set->statesCapacityIdeal]);
        self::assertSame([null, null, true], [$cleared->capacityIdealMin, $cleared->capacityIdealMax, $cleared->statesCapacityIdeal]);
        self::assertSame([null, null, false], [$absent->capacityIdealMin, $absent->capacityIdealMax, $absent->statesCapacityIdeal]);
        self::assertNotSame($absent->contentHash, $cleared->contentHash);
    }

    public function test_the_keys_of_96_are_set_cleared_or_not_stated(): void
    {
        $read = function (array $contact, array $text): VenueContent {
            $this->content->venue('a-venue', ['main_kind' => 'special'])->edit('a-venue', static fn (array $venue): array => [
                'contact' => $contact,
                'translations' => ['de' => ['summary' => 'Kurz.'] + $text],
            ] + $venue);

            return $this->reader->read($this->content->folder('a-venue'));
        };
        $values = static fn (VenueContent $venue): array => [
            $venue->contactSalutation, $venue->statesContactSalutation, $venue->hostsPhoto?->extension, $venue->statesHostsPhoto,
            $venue->translations['de']['customKind'], $venue->translations['de']['statesCustomKind'],
            $venue->translations['de']['languagesOther'], $venue->translations['de']['statesLanguagesOther'],
        ];

        self::assertSame([null, false, null, false, null, false, null, false], $values($read(['phone' => '+41441234567'], [])));
        self::assertSame(
            [null, true, null, true, null, true, null, true],
            $values($read(['salutation' => null, 'hosts_photo' => null], ['custom_kind' => null, 'languages_other' => null])),
        );
        $this->content->file('a-venue', 'hosts/wir.JPEG', TestImages::jpeg(40, 40));
        $set = $read(['salutation' => 'mr', 'hosts_photo' => 'wir.JPEG'], ['custom_kind' => 'Zirkuszelt', 'languages_other' => 'Rätoromanisch']);
        self::assertSame([ContactSalutation::Mr, true, 'jpg', true, 'Zirkuszelt', true, 'Rätoromanisch', true], $values($set));

        $this->content->file('a-venue', 'hosts/wir.JPEG', TestImages::jpeg(80, 40));
        self::assertNotSame($set->contentHash, $this->reader->read($this->content->folder('a-venue'))->contentHash, 'new bytes of the hosts photo change the hash');
    }

    public function test_several_violations_come_back_together(): void
    {
        $this->content->venue('a-venue', [
            'capacity' => ['min' => 200, 'max' => 100],
            'translations' => ['fr' => ['summary' => 'Court.']],
            'photos' => [['file' => 'fehlt.jpg']],
        ]);

        try {
            $this->reader->read($this->content->folder('a-venue'));
            self::fail('The folder should be invalid.');
        } catch (InvalidContent $exception) {
            self::assertCount(3, $exception->messages(), implode("\n", $exception->messages()));
            self::assertStringContainsString('(+2 more)', $exception->getMessage());
        }
    }

    /**
     * Review F-m1: a link could pull any file of the host into MEDIA_ROOT and public/media.
     *
     * @return iterable<string, array{callable(ContentFolder, string): string}>
     */
    public static function linkedPaths(): iterable
    {
        yield 'listed photo' => [static function (ContentFolder $c, string $outside): string {
            $c->venue('a-venue')->photo('a-venue', 'a.jpg');
            self::link($c->folder('a-venue').'/photos/a.jpg', $outside.'/fremd.jpg', TestImages::jpeg(40, 20));

            return 'photos/a.jpg: symbolic links are not allowed';
        }];
        yield 'venue.yaml' => [static function (ContentFolder $c, string $outside): string {
            $c->venue('a-venue');
            self::link($c->folder('a-venue').'/venue.yaml', $outside.'/venue.yaml');

            return 'venue.yaml: symbolic links are not allowed';
        }];
        yield 'hosts photo' => [static function (ContentFolder $c, string $outside): string {
            $c->venue('a-venue', ['contact' => ['hosts_photo' => 'a.jpg']]);
            $c->file('a-venue', 'hosts/a.jpg', TestImages::jpeg(10, 10));
            self::link($c->folder('a-venue').'/hosts/a.jpg', $outside.'/a.jpg', TestImages::jpeg(40, 20));

            return 'hosts/a.jpg: symbolic links are not allowed';
        }];
        yield 'photos folder' => [static function (ContentFolder $c, string $outside): string {
            $c->venue('a-venue')->photo('a-venue', 'a.jpg');
            self::link($c->folder('a-venue').'/photos', $outside.'/photos');

            return 'photos: symbolic links are not allowed';
        }];
        yield 'room folder' => [static function (ContentFolder $c, string $outside): string {
            $c->venue('a-venue', ['rooms' => [['key' => 'saal', 'translations' => ['de' => ['name' => 'Saal']]]]])->photo('a-venue', 'a.jpg', 'saal');
            self::link($c->folder('a-venue').'/rooms/saal', $outside.'/saal');

            return 'rooms/saal: symbolic links are not allowed';
        }];
        yield 'venue folder' => [static function (ContentFolder $c, string $outside): string {
            $c->venue('a-venue');
            self::link($c->folder('a-venue'), $outside.'/a-venue');

            return 'the venue folder is a symbolic link; symbolic links are not allowed';
        }];
    }

    /**
     * @param callable(ContentFolder, string): string $build
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('linkedPaths')]
    public function test_a_symbolic_link_fails_the_venue(callable $build): void
    {
        $outside = $this->content->path().'/outside';
        mkdir($outside, recursive: true);
        $expected = $build($this->content, $outside);

        try {
            $this->reader->read($this->content->folder('a-venue'));
            self::fail('A folder with a symbolic link should be invalid.');
        } catch (InvalidContent $exception) {
            self::assertContains($expected, $exception->messages());
        }
    }

    public function test_a_linked_venue_folder_is_still_listed(): void
    {
        $outside = $this->content->path().'/outside';
        mkdir($outside, recursive: true);
        $this->content->venue('a-venue');
        self::link($this->content->folder('a-venue'), $outside.'/a-venue');

        self::assertSame(['a-venue'], $this->reader->keys($this->content->path())['keys']);
    }

    /**
     * Moves $path to $target (or writes $bytes there instead) and puts a link to it at $path.
     */
    private static function link(string $path, string $target, ?string $bytes = null): void
    {
        if (null === $bytes) {
            rename($path, $target);
        } else {
            unlink($path);
            file_put_contents($target, $bytes);
        }
        symlink($target, $path);
    }
}
