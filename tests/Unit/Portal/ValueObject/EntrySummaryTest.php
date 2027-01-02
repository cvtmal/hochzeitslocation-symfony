<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal\ValueObject;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditTranslation;
use App\Cms\ReadModel\VenueHeader;
use App\Portal\ValueObject\EntryScreen;
use App\Portal\ValueObject\EntrySummary;
use App\Portal\ValueObject\EntrySummaryRow;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenuePlace;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

final class EntrySummaryTest extends TestCase
{
    private const string CATALOGUE = __DIR__.'/../../../../translations/portal+intl-icu.de.yaml';

    private const array TERMS = ['ceremony' => ['chapel'], 'amenity' => ['parking'], 'dining' => ['vegan'], 'style' => ['modern']];

    /**
     * @return iterable<string, array{EntryScreen, array<string, mixed>}> the screen and what is taken from a complete entry
     */
    public static function gaps(): iterable
    {
        yield 'Art' => [EntryScreen::Kind, ['mainKind' => null]];
        yield 'Lage' => [EntryScreen::Setting, ['mainTerms' => []]];
        yield 'Adresse without a street' => [EntryScreen::Address, ['street' => null]];
        yield 'Adresse without a town' => [EntryScreen::Address, ['town' => null]];
        yield 'Trauung' => [EntryScreen::Ceremony, ['terms' => ['ceremony' => []] + self::TERMS]];
        yield 'Ausstattung' => [EntryScreen::Features, ['terms' => ['amenity' => []] + self::TERMS]];
        yield 'Essen' => [EntryScreen::Food, ['terms' => ['dining' => []] + self::TERMS]];
        yield 'Fotos' => [EntryScreen::Photos, ['galleryPhotoCount' => 0]];
        yield 'Stil' => [EntryScreen::Style, ['terms' => ['style' => []] + self::TERMS]];
        yield 'Text' => [EntryScreen::Text, ['translations' => ['de' => self::translation(' ')]]];
        yield 'Kontakt' => [EntryScreen::Contact, ['inquiryEmail' => null, 'phone' => '044 123 45 67']];
        yield 'the first of several' => [EntryScreen::Food, ['terms' => ['ceremony' => ['chapel'], 'technology' => ['wifi']], 'galleryPhotoCount' => 0]];
    }

    /**
     * @param array<string, mixed> $values
     */
    #[DataProvider('gaps')]
    public function test_the_first_screen_without_a_value_decides(EntryScreen $screen, array $values): void
    {
        self::assertSame($screen, self::summary(self::complete($values), Package::Standard)->firstEmpty());
    }

    public function test_nothing_empty_is_the_overview(): void
    {
        self::assertSame(EntryScreen::Overview, self::summary(self::complete(), Package::Standard)->firstEmpty());
    }

    /** The row says Gratis, but nobody was asked yet. */
    public function test_a_location_without_a_paid_package_still_has_to_choose(): void
    {
        self::assertSame(EntryScreen::Package, self::summary(self::complete())->firstEmpty());
    }

    public function test_every_publish_gap_has_a_row_that_links_to_its_screen(): void
    {
        $screens = [];
        foreach (self::summary(self::edit(Package::Free))->rows() as $row) {
            if (null !== $row->gap) {
                self::assertFalse($row->isFilled(), $row->code);
                $screens[$row->gap] = $row->screen;
            }
        }

        $gaps = array_filter((new \ReflectionClass(VenueEdit::class))->getConstants(), static fn (string $name): bool => str_starts_with($name, 'MISSING_'), \ARRAY_FILTER_USE_KEY);
        self::assertEqualsCanonicalizing([...array_values($gaps), EntrySummary::MISSING_INQUIRY_EMAIL], array_keys($screens));
        self::assertSame(EntryScreen::Text, $screens[VenueEdit::MISSING_SUMMARY]);
        self::assertSame(EntryScreen::Kind, $screens[VenueEdit::MISSING_MAIN_KIND]);
        self::assertSame(EntryScreen::Photos, $screens[VenueEdit::MISSING_PHOTO]);
        self::assertSame(EntryScreen::Contact, $screens[EntrySummary::MISSING_INQUIRY_EMAIL]);
    }

    public function test_every_screen_but_the_overview_has_a_row(): void
    {
        $screens = array_map(static fn (EntrySummaryRow $row): EntryScreen => $row->screen, self::summary(self::complete())->rows());

        foreach (EntryScreen::cases() as $screen) {
            self::assertSame(EntryScreen::Overview !== $screen, \in_array($screen, $screens, true), $screen->value);
        }
    }

    public function test_an_own_kind_stands_for_the_kind(): void
    {
        $row = self::row(self::complete(['mainKind' => VenueKind::Special, 'translations' => ['de' => self::translation('Kurz', 'Gewächshaus')]]), 'kind');

        self::assertSame('Gewächshaus', $row->text);
        self::assertNull(self::row(self::complete(), 'kind')->text);
        self::assertSame([VenueKind::Castle], self::row(self::complete(), 'kind')->terms);
    }

    public function test_a_requested_package_is_shown(): void
    {
        self::assertSame([Package::Free], self::row(self::complete(), 'package')->terms);
        self::assertSame([Package::Premium], self::row(self::complete(), 'package', Package::Premium)->terms);
    }

    public function test_the_catalogue_names_every_row(): void
    {
        $catalogue = Yaml::parseFile(self::CATALOGUE);
        self::assertIsArray($catalogue);

        self::assertSame(
            array_map(static fn (EntrySummaryRow $row): string => $row->code, self::summary(self::complete())->rows()),
            array_keys($catalogue['entry']['summary']['row']),
        );
    }

    private static function summary(VenueEdit $edit, ?Package $requested = null): EntrySummary
    {
        return EntrySummary::of($edit, 'de', $requested);
    }

    private static function row(VenueEdit $edit, string $code, ?Package $requested = null): EntrySummaryRow
    {
        foreach (self::summary($edit, $requested)->rows() as $row) {
            if ($row->code === $code) {
                return $row;
            }
        }

        self::fail('No row '.$code);
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function complete(array $values = []): VenueEdit
    {
        return self::edit(Package::Free, $values + [
            'translations' => ['de' => self::translation('Kurz')],
            'mainKind' => VenueKind::Castle,
            'mainTerms' => ['setting' => 'lake'],
            'terms' => self::TERMS,
            'street' => 'Seestrasse 1',
            'town' => '8706 Meilen',
            'galleryPhotoCount' => 1,
            'inquiryEmail' => 'info@example.ch',
        ]);
    }

    private static function translation(string $summary, ?string $customKind = null): VenueEditTranslation
    {
        return new VenueEditTranslation('de', 'schloss', $summary, null, null, null, null, null, null, null, null, null, null, $customKind, null);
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
