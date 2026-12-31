<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal\ValueObject;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditTranslation;
use App\Cms\ReadModel\VenueHeader;
use App\Portal\ValueObject\CompletenessItem;
use App\Portal\ValueObject\LocationCard;
use App\Portal\ValueObject\ProfileCompleteness;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenuePlace;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class ProfileCompletenessTest extends TestCase
{
    private const CATALOGUE = __DIR__.'/../../../../translations/portal+intl-icu.de.yaml';

    private const ALL = ['summary', 'description', 'main_kind', 'setting', 'style', 'address', 'photos', 'inquiry_email', 'phone_or_website', 'prices', 'ceremony', 'amenity', 'catering'];

    public function test_a_standard_venue_with_everything_is_complete(): void
    {
        $completeness = ProfileCompleteness::of(self::complete(Package::Standard), 'de');

        self::assertSame(self::ALL, self::codes($completeness->items()));
        self::assertSame([], $completeness->missing());
        self::assertTrue($completeness->isComplete());
        self::assertSame(100, $completeness->percent());
    }

    public function test_an_empty_free_venue_misses_everything_but_contact_and_prices(): void
    {
        $completeness = ProfileCompleteness::of(self::edit(Package::Free), 'de');

        $expected = array_values(array_diff(self::ALL, ['phone_or_website', 'prices']));
        self::assertSame($expected, self::codes($completeness->items()));
        self::assertSame($expected, self::codes($completeness->missing()));
        self::assertSame(0, $completeness->percent());
        self::assertFalse($completeness->isComplete());
    }

    public function test_an_empty_standard_venue_also_asks_for_contact_and_prices(): void
    {
        self::assertSame(self::ALL, self::codes(ProfileCompleteness::of(self::edit(Package::Standard), 'de')->missing()));
        self::assertSame(self::ALL, self::codes(ProfileCompleteness::of(self::edit(Package::Premium), 'de')->missing()));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function rules(): iterable
    {
        yield 'summary' => ['summary', ['translations' => ['de' => self::translation(summary: 'Kurz')]]];
        yield 'description' => ['description', ['translations' => ['de' => self::translation(description: 'Lang')]]];
        yield 'main kind' => ['main_kind', ['mainKind' => VenueKind::Castle]];
        yield 'setting' => ['setting', ['terms' => ['setting' => ['lake']]]];
        yield 'style' => ['style', ['terms' => ['style' => ['rustic']]]];
        yield 'address' => ['address', ['street' => 'Seestrasse 1', 'town' => '8706 Meilen']];
        yield 'five photos' => ['photos', ['galleryPhotoCount' => 5]];
        yield 'inquiry e-mail' => ['inquiry_email', ['inquiryEmail' => 'info@example.ch']];
        yield 'phone' => ['phone_or_website', ['phone' => '044 123 45 67']];
        yield 'website' => ['phone_or_website', ['website' => 'https://example.ch']];
        yield 'room rent' => ['prices', ['roomRentFromRappen' => 50000]];
        yield 'menu' => ['prices', ['menuFromRappen' => 9000]];
        yield 'minimum spend' => ['prices', ['minimumSpendRappen' => 1000000]];
        yield 'price level' => ['prices', ['priceLevel' => PriceLevel::Medium]];
        yield 'ceremony' => ['ceremony', ['terms' => ['ceremony' => ['chapel']]]];
        yield 'amenity' => ['amenity', ['terms' => ['amenity' => ['dance_floor']]]];
        yield 'catering' => ['catering', ['catering' => Catering::InHouse]];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('rules')]
    public function test_a_filled_field_ticks_its_item_and_nothing_else(string $code, array $values): void
    {
        $missing = self::codes(ProfileCompleteness::of(self::edit(Package::Standard, $values), 'de')->missing());

        self::assertSame(array_values(array_diff(self::ALL, [$code])), $missing);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function gaps(): iterable
    {
        yield 'summary of spaces' => ['summary', ['translations' => ['de' => self::translation(summary: '   ', description: 'Lang')]]];
        yield 'summary in another locale only' => ['summary', ['translations' => ['fr' => self::translation(summary: 'Court')]]];
        yield 'street without town' => ['address', ['street' => 'Seestrasse 1', 'town' => null]];
        yield 'town without street' => ['address', ['street' => ' ', 'town' => '8706 Meilen']];
        yield 'four photos' => ['photos', ['galleryPhotoCount' => 4]];
        yield 'an empty setting group' => ['setting', ['terms' => ['setting' => []]]];
        yield 'room rent to only' => ['prices', ['roomRentToRappen' => 50000]];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('gaps')]
    public function test_a_half_filled_field_leaves_its_item_missing(string $code, array $values): void
    {
        $missing = self::codes(ProfileCompleteness::of(self::edit(Package::Standard, $values), 'de')->missing());

        self::assertContains($code, $missing);
    }

    public function test_a_free_venue_needs_only_its_one_photo(): void
    {
        $free = ProfileCompleteness::of(self::edit(Package::Free, ['galleryPhotoCount' => 1]), 'de');
        $standard = ProfileCompleteness::of(self::edit(Package::Standard, ['galleryPhotoCount' => 1]), 'de');

        self::assertNotContains('photos', self::codes($free->missing()));
        self::assertContains('photos', self::codes($standard->missing()));
        self::assertNotContains('photos', self::codes(ProfileCompleteness::of(self::edit(Package::Premium, ['galleryPhotoCount' => 5]), 'de')->missing()));
    }

    public function test_the_percent_is_rounded_down_and_100_only_when_complete(): void
    {
        // 12 of 13: 92.3 → 92.
        $one = ProfileCompleteness::of(self::complete(Package::Standard, ['catering' => null]), 'de');
        self::assertSame(92, $one->percent());
        self::assertSame(['catering'], self::codes($one->missing()));

        // 2 of 11 on Gratis: 18.18 → 18.
        $free = ProfileCompleteness::of(self::edit(Package::Free, ['mainKind' => VenueKind::Castle, 'catering' => Catering::InHouse]), 'de');
        self::assertSame(18, $free->percent());

        // 1 of 13: 7.69 → 7.
        self::assertSame(7, ProfileCompleteness::of(self::edit(Package::Standard, ['catering' => Catering::InHouse]), 'de')->percent());
    }

    public function test_each_item_names_its_card_and_photos_the_photos_page(): void
    {
        $cards = [];
        foreach (ProfileCompleteness::of(self::edit(Package::Standard), 'de')->items() as $item) {
            $cards[$item->code] = $item->card;
            self::assertSame('location.completeness.item.'.$item->code, $item->labelKey);
        }

        self::assertSame([
            'summary' => LocationCard::Texts,
            'description' => LocationCard::Texts,
            'main_kind' => LocationCard::Terms,
            'setting' => LocationCard::Terms,
            'style' => LocationCard::Terms,
            'address' => LocationCard::Address,
            'photos' => null,
            'inquiry_email' => LocationCard::Contact,
            'phone_or_website' => LocationCard::Contact,
            'prices' => LocationCard::Prices,
            'ceremony' => LocationCard::Wedding,
            'amenity' => LocationCard::Wedding,
            'catering' => LocationCard::Wedding,
        ], $cards);
    }

    /**
     * The labels are built at runtime, so `debug:translation` cannot see a missing one.
     */
    public function test_the_catalogue_names_every_item(): void
    {
        $catalogue = Yaml::parseFile(self::CATALOGUE);
        self::assertIsArray($catalogue);
        $labels = $catalogue['location']['completeness']['item'] ?? null;
        self::assertIsArray($labels);

        foreach (self::ALL as $code) {
            self::assertIsString($labels[$code] ?? null, $code);
            self::assertNotSame('', trim($labels[$code]), $code);
        }
        self::assertCount(\count(self::ALL), $labels);
    }

    /**
     * @param list<CompletenessItem> $items
     *
     * @return list<string>
     */
    private static function codes(array $items): array
    {
        return array_map(static fn (CompletenessItem $item): string => $item->code, $items);
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function complete(Package $package, array $values = []): VenueEdit
    {
        return self::edit($package, $values + [
            'translations' => ['de' => self::translation(summary: 'Kurz', description: 'Lang')],
            'mainKind' => VenueKind::Castle,
            'terms' => ['setting' => ['lake'], 'style' => ['rustic'], 'ceremony' => ['chapel'], 'amenity' => ['dance_floor']],
            'street' => 'Seestrasse 1',
            'town' => '8706 Meilen',
            'galleryPhotoCount' => 5,
            'inquiryEmail' => 'info@example.ch',
            'phone' => '044 123 45 67',
            'priceLevel' => PriceLevel::Medium,
            'catering' => Catering::InHouse,
        ]);
    }

    private static function translation(string $summary = '', ?string $description = null): VenueEditTranslation
    {
        return new VenueEditTranslation('de', 'schloss', $summary, $description, null, null, null, null, null, null, null, null, null, null, null);
    }

    /**
     * An empty venue of the package; `$values` overrides `VenueEdit`'s arguments by name, plus `street`.
     *
     * @param array<string, mixed> $values
     */
    private static function edit(Package $package, array $values = []): VenueEdit
    {
        $street = $values['street'] ?? null;
        unset($values['street']);
        \assert(null === $street || \is_string($street));

        $header = new VenueHeader(
            number: 61,
            id: '01900000-0000-7000-8000-000000000061',
            name: 'Schloss',
            package: $package,
            award: null,
            packageGranted: false,
            status: VenueStatus::Unpublished,
            isPublished: false,
            place: new VenuePlace(null, null, null),
            street: $street,
            zip: null,
            slug: null,
            contentKey: null,
            cmsEditedAt: null,
            updatedAt: new \DateTimeImmutable('2026-12-14 10:00:00'),
            lastEditor: null,
            cover: null,
        );

        return new VenueEdit(...$values + [
            'header' => $header,
            'loadedAt' => 'token',
            'capacityMin' => null,
            'capacityIdealMin' => null,
            'capacityIdealMax' => null,
            'capacityMax' => 100,
            'town' => null,
            'cantonCode' => null,
            'lat' => null,
            'lng' => null,
            'coordinatesFromTown' => false,
            'stationKm' => null,
            'stationName' => null,
            'highwayKm' => null,
            'highwayName' => null,
            'airportKm' => null,
            'airportName' => null,
            'stationManual' => false,
            'highwayManual' => false,
            'airportManual' => false,
            'phone' => null,
            'inquiryEmail' => null,
            'website' => null,
            'contactPerson' => null,
            'instagram' => null,
            'contactSalutation' => null,
            'priceLevel' => null,
            'capacityStanding' => null,
            'party' => null,
            'hasCurfew' => null,
            'curfewAt' => null,
            'curfewExtendable' => null,
            'hotelNearbyKm' => null,
            'catering' => null,
            'corkageRappen' => null,
            'overnightRooms' => null,
            'parkingSpaces' => null,
            'parkingFree' => null,
            'translations' => [],
            'terms' => [],
            'mainTerms' => [],
            'mainKind' => null,
            'aperoLocation' => false,
            'galleryPhotoCount' => 0,
            'googlePlaceId' => null,
            'googleRatingHidden' => false,
            'regions' => [],
            'roomRentFromRappen' => null,
            'roomRentToRappen' => null,
            'menuFromRappen' => null,
            'minimumSpendRappen' => null,
            'externalCatererFeeRappen' => null,
            'legalName' => null,
            'billingAddress' => null,
            'teamNote' => null,
            'hostsPhoto' => null,
            'offerFrom' => null,
            'offerUntil' => null,
            'videoUrl' => null,
            'weddingPackages' => [],
            'partners' => [],
            'faqEntries' => [],
        ]);
    }
}
