<?php

declare(strict_types=1);

namespace App\Tests\Unit\Portal;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueHeader;
use App\Portal\Form\EntryTextProposal;
use App\Shared\Twig\SwissFormatExtension;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenuePlace;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Loader\YamlFileLoader;
use Symfony\Component\Translation\LocaleSwitcher;
use Symfony\Component\Translation\Translator;

/**
 * R-79 with the site's own German catalogues.
 */
final class EntryTextProposalTest extends TestCase
{
    private const array SETTINGS = ['river', 'lake', 'countryside', 'mountains', 'city', 'forest'];

    /**
     * @return iterable<string, array{string, ?VenueKind, ?string, list<string>, int, ?string}>
     */
    public static function proposals(): iterable
    {
        $guests = ' Hier feiern bis zu 150 Gäste.';
        $long = 'Kulturschloss Seeblick mit Gästehaus am Park und Hotel zur alten Mühle samt Orangerie und Kapelle';

        yield 'all four answers' => ['Schloss Seeblick', VenueKind::Castle, 'lake', ['romantic', 'elegant'], 150, 'Schloss Seeblick ist ein Schloss am See: romantisch und elegant.'.$guests];
        yield 'villa' => ['Seehaus', VenueKind::Villa, 'lake', ['modern'], 150, 'Seehaus ist eine Villa am See: modern.'.$guests];
        yield 'special' => ['Seehaus', VenueKind::Special, 'forest', [], 150, 'Seehaus ist eine besondere Hochzeitslocation im Wald.'.$guests];
        yield 'no kind' => ['Seehaus', null, 'city', [], 150, 'Seehaus ist eine Hochzeitslocation in der Stadt.'.$guests];
        yield 'no Lage' => ['Seehaus', VenueKind::Hotel, null, ['boho'], 150, 'Seehaus ist ein Hotel: boho.'.$guests];
        yield 'only the name' => ['Seehaus', null, null, [], 150, 'Seehaus ist eine Hochzeitslocation.'.$guests];
        yield 'three words' => ['Seehaus', VenueKind::Hotel, 'lake', ['romantic', 'rustic', 'elegant'], 150, 'Seehaus ist ein Hotel am See: romantisch, rustikal und elegant.'.$guests];
        yield 'four stored words' => ['Seehaus', VenueKind::Hotel, 'lake', ['romantic', 'rustic', 'elegant', 'modern'], 150, 'Seehaus ist ein Hotel am See: romantisch, rustikal und elegant.'.$guests];
        yield 'a thousand guests' => ['Seehaus', VenueKind::Hall, null, [], 1200, 'Seehaus ist ein Hochzeitssaal. Hier feiern bis zu 1\'200 Gäste.'];
        yield 'a long name drops the guests' => [$long, VenueKind::Castle, 'lake', ['romantic', 'elegant'], 150, $long.' ist ein Schloss am See: romantisch und elegant.'];
        yield 'a name that leaves no room' => [str_repeat('a', 150), VenueKind::Castle, 'lake', [], 150, null];
    }

    /**
     * @param list<string> $styles
     */
    #[DataProvider('proposals')]
    public function test_the_proposal(string $name, ?VenueKind $kind, ?string $setting, array $styles, int $guests, ?string $expected): void
    {
        self::assertSame($expected, $this->proposal()->forVenue(self::edit($name, $kind, $setting, $styles, $guests)));
    }

    public function test_every_kind_and_lage_fits_with_the_longest_words(): void
    {
        $proposal = $this->proposal();
        foreach (VenueKind::cases() as $kind) {
            foreach (self::SETTINGS as $setting) {
                $text = $proposal->forVenue(self::edit(str_repeat('n', 36), $kind, $setting, ['romantic', 'industrial', 'historic'], 150));

                self::assertNotNull($text);
                self::assertLessThanOrEqual(160, mb_strlen($text));
                self::assertStringEndsWith('Hier feiern bis zu 150 Gäste.', $text);
                self::assertStringNotContainsString('term.', $text);
            }
        }
    }

    private function proposal(): EntryTextProposal
    {
        $translator = new Translator('de');
        $translator->addLoader('yaml', new YamlFileLoader());
        foreach (['portal', 'venues'] as $domain) {
            $translator->addResource('yaml', __DIR__.'/../../../translations/'.$domain.'+intl-icu.de.yaml', 'de', $domain.'+intl-icu');
        }

        return new EntryTextProposal($translator, new SwissFormatExtension(new LocaleSwitcher('de', [])));
    }

    /**
     * @param list<string> $styles
     */
    private static function edit(string $name, ?VenueKind $kind, ?string $setting, array $styles, int $guests): VenueEdit
    {
        $header = new VenueHeader(
            number: 61,
            id: '01900000-0000-7000-8000-000000000061',
            name: $name,
            package: Package::Free,
            award: null,
            packageGranted: false,
            status: VenueStatus::Unpublished,
            isPublished: false,
            place: new VenuePlace(null, null, null),
            street: null,
            zip: null,
            slug: null,
            contentKey: null,
            cmsEditedAt: null,
            updatedAt: new \DateTimeImmutable('2026-12-14 10:00:00'),
            lastEditor: null,
            cover: null,
        );

        return new VenueEdit(...[
            'header' => $header,
            'loadedAt' => 'token',
            'capacityMin' => null,
            'capacityIdealMin' => null,
            'capacityIdealMax' => null,
            'capacityMax' => $guests,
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
            'terms' => ['style' => $styles],
            'mainTerms' => null === $setting ? [] : ['setting' => $setting],
            'mainKind' => $kind,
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
