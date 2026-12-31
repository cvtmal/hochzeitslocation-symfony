<?php

declare(strict_types=1);

namespace App\Tests\Support\Venues;

use App\Factory\RoomFactory;
use App\Factory\RoomTranslationFactory;
use App\Factory\VenueDocumentFactory;
use App\Factory\VenueDocumentTranslationFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenuePhotoTranslationFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\Entity\Canton;
use App\Geo\Entity\Town;
use App\Media\ValueObject\GeneratedImage;
use App\Media\ValueObject\ImageVariants;
use App\Shared\Uid\EntityId;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\Seating;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use App\Venues\ValueObject\VideoLink;
use Doctrine\ORM\EntityManagerInterface;

use function Zenstruck\Foundry\Persistence\repository;

/**
 * The venues of the detail-page tests (#8), built with the Foundry factories: a "full" venue
 * with every section of DP-2 to DP-17 and a "minimal" one with only the required fields.
 * Callers run inside a rolled-back transaction and use the Factories trait.
 */
final class DetailVenues
{
    public const FULL_SLUG = 'schloss-seeblick';
    public const FULL_PHONE = '+41441234567';
    public const MINIMAL_SLUG = 'gartenhaus-minimal';

    public static function full(EntityManagerInterface $em, string $slug = self::FULL_SLUG, string $name = 'Schloss Seeblick'): Venue
    {
        $venue = VenueFactory::new()->mainKind(VenueKind::Castle)->package(Package::Premium)->award(Award::BeliebteLocation)->create([
            'name' => $name,
            'status' => VenueStatus::Published,
            'town' => self::town('Zürich'),
            'capacityMin' => 50,
            'capacityMax' => 300,
            'street' => 'Seestrasse 1',
        ]);
        $venue->changeContact(self::FULL_PHONE, 'info@seeblick.example', 'https://seeblick.example', 'Anna Muster');
        $venue->changeDistances('0.9', 'Zürich Stadelhofen', '3.2', null, '12.0', 'Zürich');
        $venue->describeCatering(Catering::InHouseOrOwn, null);
        $venue->changePriceLevel(PriceLevel::Medium);
        $venue->changeStandingCapacity(1500);
        $venue->describePartyRules(PartyAllowed::Limited, true, new \DateTimeImmutable('1970-01-01 02:00:00'), null);
        $venue->changeInstagram('https://www.instagram.com/schloss.seeblick');
        $venue->changeAperoLocation(true);
        $em->flush();

        $translation = VenueTranslationFactory::createOne([
            'venue' => $venue,
            'slug' => $slug,
            'summary' => 'Ein Schloss am See.',
            'description' => "Erster Absatz über das Schloss.\n\nZweiter Absatz mit dem Park.",
            'metaDescription' => 'Schloss Seeblick: Hochzeit am See.',
            'parkingText' => '100 Parkplätze (kostenlos)',
        ]);
        $translation->describeWedding('Romantisch am Wasser', 'Musik im Saal bis 2 Uhr.');
        $em->flush();

        // The Haupt-Art is castle (above): one weitere Art, one Stil, and an Apéro-Location (#59).
        VenueTermFactory::new()->term(TermGroup::Kind, 'villa')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Style, 'romantic')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Setting, 'lake')->main()->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Infrastructure, 'stage')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Infrastructure, 'wifi')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Surroundings, 'garden')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Ceremony, 'free_ceremony')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Amenity, 'dance_floor')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Dining, 'gluten_free')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Dining, 'vegetarian')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Usage, 'exclusive')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Language, 'de')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Language, 'en')->create(['venue' => $venue]);

        foreach (['Preisliste', 'Menüvorschläge'] as $i => $title) {
            $document = VenueDocumentFactory::createOne(['venue' => $venue, 'position' => $i + 1]);
            VenueDocumentTranslationFactory::createOne(['document' => $document, 'title' => $title]);
        }

        $hall = RoomFactory::createOne(['venue' => $venue, 'position' => 1, 'areaM2' => 220, 'daylight' => true]);
        $hall->offerSeating(Seating::Banquet, 50, 180);
        $hall->offerSeating(Seating::Apero, null, 300);
        $em->flush();
        RoomTranslationFactory::createOne(['room' => $hall, 'name' => 'Rittersaal', 'description' => 'Der grosse Saal mit Kronleuchtern.']);
        $cellar = RoomFactory::createOne(['venue' => $venue, 'position' => 2, 'areaM2' => null]);
        RoomTranslationFactory::createOne(['room' => $cellar, 'name' => 'Gewölbekeller']);

        VenuePhotoFactory::createOne(['venue' => $venue, 'room' => $hall, 'position' => 2]);
        $hallPhoto = VenuePhotoFactory::createOne(['venue' => $venue, 'room' => $hall, 'position' => 1]);
        VenuePhotoTranslationFactory::createOne(['photo' => $hallPhoto, 'alt' => 'Der Rittersaal']);
        foreach ([1, 2, 3] as $position) {
            $photo = VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position]);
            if ($position < 3) {
                VenuePhotoTranslationFactory::createOne(['photo' => $photo, 'alt' => 'Aussicht '.$position]);
            }
        }

        return $venue;
    }

    /**
     * Gives a venue what the cards of #70 edit: prices with a Menü-ab price (so a computed level), two
     * Hochzeitspakete, two partners, a video and the three answers in its `de` row. Rows go in out of order.
     */
    public static function withPricesAndLists(EntityManagerInterface $em, Venue $venue): Venue
    {
        $venue->changePrices(150_000, 400_000, 14_500, 500_000, null, null);
        $venue->changeVideo(VideoLink::fromInput('https://vimeo.com/76979871'));
        $em->flush();

        $connection = $em->getConnection();
        $connection->executeStatement(
            "UPDATE venue_translations SET answer_unique = 'Der Blick über den See.', answer_photo_spot = 'Am Steg', answer_tip = NULL WHERE venue_id = ? AND locale = 'de'",
            [$venue->id()],
        );
        foreach ([[2, 'Abendpaket', 1_250_000, 'flat', null, null], [1, 'Ganztag', 18_500, 'per_guest', "Apéro\nMenü", 40]] as [$position, $title, $rappen, $unit, $content, $minGuests]) {
            $connection->insert('venue_wedding_packages', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => $position, 'title' => $title, 'price_rappen' => $rappen, 'price_unit' => $unit, 'content' => $content, 'min_guests' => $minGuests]);
        }
        foreach ([[2, 'dj', 'DJ Beat', null], [1, 'photography', 'Foto Muster', 'https://foto.example']] as [$position, $category, $name, $website]) {
            $connection->insert('venue_partners', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => $position, 'category' => $category, 'name' => $name, 'website' => $website]);
        }

        return $venue;
    }

    /**
     * Gives a venue two «Häufige Fragen» (#83), inserted out of position order: 1 «Gibt es Parkplätze?» with a
     * two-line answer, 2 «Dürfen Hunde mit?».
     */
    public static function withFaqEntries(EntityManagerInterface $em, Venue $venue): Venue
    {
        $connection = $em->getConnection();
        foreach ([[2, 'Dürfen Hunde mit?', 'Ja, an der Leine.'], [1, 'Gibt es Parkplätze?', "Ja, 40 vor dem Haus.\nSie sind gratis."]] as [$position, $question, $answer]) {
            $connection->insert('venue_faq_entries', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => $position, 'question' => $question, 'answer' => $answer]);
        }

        return $venue;
    }

    /**
     * Gives a venue the numbers of #83 beside their ticks: Zapfengeld CHF 15 per bottle (`amenity.corkage`, a Standard
     * field), 12 rooms on site (`amenity.overnight`), 40 free parking spaces (`amenity.parking`), and catering
     * «Hauseigen oder eigener Caterer». Ticks go in out of order.
     */
    public static function withFormCleanup(EntityManagerInterface $em, Venue $venue, ?bool $parkingFree = true): Venue
    {
        $venue->describeCatering(Catering::InHouseOrOwn, 1_500);
        $venue->changeOvernightRooms(12);
        $venue->describeParking(40, $parkingFree);
        $em->flush();

        foreach (['parking', 'overnight', 'corkage'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Amenity, $code)->create(['venue' => $venue]);
        }

        return $venue;
    }

    /** The food options of #90 in list order, code => German label. */
    public const array FOOD_LABELS = [
        'lactose_free' => 'Laktosefrei',
        'organic' => 'Bio',
        'diabetic' => 'Diabetiker',
        'no_pork' => 'Ohne Schweinefleisch',
        'regional_seasonal' => 'Regional und saisonal',
        'flying_dinner' => 'Flying Dinner / Fingerfood',
        'midnight_snack' => 'Mitternachtssnack',
        'next_day_brunch' => 'Brunch am Tag danach',
    ];

    /**
     * Gives a venue the food options of #90 (FOOD_LABELS), «Eigene Küche» and the «Mobiliar» partner Stuhl und Tisch.
     */
    public static function withFoodAndFurniture(EntityManagerInterface $em, Venue $venue): Venue
    {
        foreach (array_keys(self::FOOD_LABELS) as $code) {
            VenueTermFactory::new()->term(TermGroup::Dining, $code)->create(['venue' => $venue]);
        }
        VenueTermFactory::new()->term(TermGroup::Infrastructure, 'own_kitchen')->create(['venue' => $venue]);
        $em->getConnection()->insert('venue_partners', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => 1, 'category' => 'furniture', 'name' => 'Stuhl und Tisch', 'website' => null]);

        return $venue;
    }

    public const BILLING_NAME = 'Seeblick Betriebs AG';
    public const BILLING_ADDRESS = "Seeblick Betriebs AG\nPostfach 4711\n8001 Zürich";

    /**
     * Gives a venue the #79 «Ausstattung» fields: two table shapes, Live-Band, candles and confetti, a changing room
     * and a coordinator, the drinks flat rate, an external caterer's fee of CHF 800 beside a menu price of CHF 145, a
     * hotel 2.5 km away, an extendable curfew at 02:00, billing details (BILLING_NAME, BILLING_ADDRESS, which no
     * public page may show) and an offer from $offerFrom until $offerUntil (both `Y-m-d`) in its `de` row. Terms go in out of order.
     */
    public static function withAusstattung(EntityManagerInterface $em, Venue $venue, string $offerFrom = '2026-11-01', string $offerUntil = '2099-03-31'): Venue
    {
        $venue->changePrices($venue->roomRentFromRappen(), $venue->roomRentToRappen(), 14_500, $venue->minimumSpendRappen(), null, 80_000);
        $venue->describeOvernight('2.5');
        $venue->describePartyRules($venue->party() ?? PartyAllowed::Limited, true, new \DateTimeImmutable('1970-01-01 02:00:00'), true);
        $venue->changeBilling(self::BILLING_NAME, self::BILLING_ADDRESS);
        $em->flush();

        foreach ([
            [TermGroup::TableShape, 'long_table'], [TermGroup::TableShape, 'round_tables'],
            [TermGroup::Rules, 'confetti'], [TermGroup::Rules, 'candles'], [TermGroup::Rules, 'live_band'],
            [TermGroup::Service, 'coordinator'], [TermGroup::Service, 'changing_room'],
            [TermGroup::Dining, 'drinks_flat_rate'],
        ] as [$group, $code]) {
            VenueTermFactory::new()->term($group, $code)->create(['venue' => $venue]);
        }

        $connection = $em->getConnection();
        $connection->executeStatement('UPDATE venues SET offer_from = CAST(? AS DATE), offer_until = CAST(? AS DATE) WHERE id = ?', [$offerFrom, $offerUntil, $venue->id()]);
        $connection->executeStatement("UPDATE venue_translations SET offer_text = 'Nov.–März −20 % auf die Saalmiete' WHERE venue_id = ? AND locale = 'de'", [$venue->id()]);

        return $venue;
    }

    public const TEAM_NOTE = 'Bitte vor dem Aufschalten anrufen, Codewort Seerose.';
    public const CUSTOM_KIND = 'Umgebaute *Seilbahnstation*';
    public const LANGUAGES_OTHER = 'Rätoromanisch, Gebärdensprache';

    /**
     * Gives a venue the texts of #96: a note to the team (TEAM_NOTE, which no public page may show), the salutation,
     * the Haupt-Art «Besondere Location» with its own words (CUSTOM_KIND, with Markdown characters) and further
     * languages (LANGUAGES_OTHER), both in its `de` row.
     */
    public static function withContactExtras(EntityManagerInterface $em, Venue $venue): Venue
    {
        $venue->changeTeamNote(self::TEAM_NOTE);
        $venue->changeContactSalutation(ContactSalutation::Ms);
        $venue->changeMainKind(VenueKind::Special);
        $em->flush();
        $em->getConnection()->executeStatement(
            "UPDATE venue_translations SET custom_kind = ?, languages_other = ? WHERE venue_id = ? AND locale = 'de'",
            [self::CUSTOM_KIND, self::LANGUAGES_OTHER, $venue->id()],
        );

        return $venue;
    }

    public const HOSTS_PHOTO_ID = '0199a1b2-0000-7000-8000-000000000096';

    /** Gives a venue a photo of the hosts (#96), the columns only: no file exists. */
    public static function withHostsPhoto(EntityManagerInterface $em, Venue $venue): Venue
    {
        $image = new GeneratedImage(800, 600, '#336699', ImageVariants::fromArray(['widths' => [360, 640], 'formats' => ['avif', 'webp', 'jpg']]));
        $venue->changeHostsPhoto(self::HOSTS_PHOTO_ID, $image, 'cms/hosts-test/hosts.jpg');
        $em->flush();

        return $venue;
    }

    public static function minimal(string $slug = self::MINIMAL_SLUG, string $name = 'Gartenhaus Minimal', ?VenueKind $mainKind = null): Venue
    {
        $factory = null === $mainKind ? VenueFactory::new() : VenueFactory::new()->mainKind($mainKind);
        $venue = $factory->create([
            'name' => $name,
            'status' => VenueStatus::Published,
            'town' => self::town('Bern'),
            'capacityMin' => null,
            'capacityMax' => 80,
            'street' => null,
        ]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => $slug, 'summary' => 'Ein kleines Gartenhaus.']);

        return $venue;
    }

    /** A published venue with no place at all (#21). */
    public static function withoutPlace(string $slug = 'wiesenhof-ohne-ort', string $name = 'Wiesenhof Ohne Ort'): Venue
    {
        return self::locationless($slug, $name, null);
    }

    /** A published venue that knows only its canton, as most of the owner's data does (#21). */
    public static function inCantonOnly(string $slug = 'scheune-nur-kanton', string $name = 'Scheune Nur Kanton', string $cantonCode = 'zh'): Venue
    {
        $canton = repository(Canton::class)->find($cantonCode);
        \assert($canton instanceof Canton);

        return self::locationless($slug, $name, $canton);
    }

    /** A published venue with a canton and a pin but no town, as production's after the go-live import. */
    public static function inCantonWithPin(string $lat, string $lng, string $slug = 'scheune-mit-pin', string $name = 'Scheune Mit Pin', string $cantonCode = 'zh'): Venue
    {
        $canton = repository(Canton::class)->find($cantonCode);
        \assert($canton instanceof Canton);

        return self::locationless($slug, $name, $canton, null, ['lat' => $lat, 'lng' => $lng]);
    }

    /** A published venue that knows only a region text (#21). */
    public static function inRegionOnly(EntityManagerInterface $em, string $region, string $slug = 'remise-nur-region', string $name = 'Remise Nur Region'): Venue
    {
        $venue = self::locationless($slug, $name, null, $region);
        $em->flush();

        return $venue;
    }

    public static function town(string $name): Town
    {
        $town = repository(Town::class)->findOneBy(['name' => $name]);
        \assert($town instanceof Town);

        return $town;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private static function locationless(string $slug, string $name, ?Canton $canton, ?string $region = null, array $attributes = []): Venue
    {
        $venue = VenueFactory::new()->withoutLocation($canton)->create($attributes + [
            'name' => $name,
            'status' => VenueStatus::Published,
            'capacityMin' => null,
            'capacityMax' => 80,
        ]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => $slug, 'summary' => 'Ein Ort für die Hochzeit.'])->changeRegion($region);

        return $venue;
    }
}
