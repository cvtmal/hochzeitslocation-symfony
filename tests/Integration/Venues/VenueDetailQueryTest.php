<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\RoomFactory;
use App\Factory\RoomTranslationFactory;
use App\Factory\VenueDocumentFactory;
use App\Factory\VenueDocumentTranslationFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenuePhotoTranslationFactory;
use App\Factory\VenueSlugHistoryFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Geo\ValueObject\Canton;
use App\Media\ValueObject\Picture;
use App\Shared\Translation\TranslationJoin;
use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Integration\Search\ListingQueryTest;
use App\Tests\Support\Search\ExpertReports;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ReadModel\DetailDocument;
use App\Venues\ReadModel\DetailFactGroup;
use App\Venues\ReadModel\DetailFaqEntry;
use App\Venues\ReadModel\DetailPartner;
use App\Venues\ReadModel\DetailPrices;
use App\Venues\ReadModel\DetailRoom;
use App\Venues\ReadModel\DetailSeating;
use App\Venues\ReadModel\DetailStory;
use App\Venues\ReadModel\DetailWeddingPackage;
use App\Venues\ReadModel\VenueDetailQuery;
use App\Venues\ValueObject\Access;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\Seating;
use App\Venues\ValueObject\Term;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenuePlace;
use Doctrine\Bundle\DoctrineBundle\Middleware\BacktraceDebugDataHolder;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

final class VenueDetailQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;
    private Connection $connection;
    private VenueDetailQuery $query;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);
        $locale = ListingQueryTest::enabledLocale();
        $this->query = new VenueDetailQuery($this->connection, new TranslationJoin($locale), $locale, $translator, new MockClock('2026-10-30 10:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_image_urls_are_share_image_paths_up_to_the_limit(): void
    {
        $venue = DetailVenues::full($this->em);
        $detail = $this->query->detail($venue->number(), 'de');
        self::assertNotNull($detail);

        $urls = $detail->imageUrls(1);

        self::assertCount(1, $urls);
        self::assertSame($detail->photos[0]->shareImage()->url, $urls[0]);
        self::assertMatchesRegularExpression('#^/media/\d+/[0-9a-f-]+-1280\.jpg$#', $urls[0]);
    }

    public function test_a_venue_without_photos_has_no_image_urls(): void
    {
        $venue = DetailVenues::minimal();
        $detail = $this->query->detail($venue->number(), 'de');
        self::assertNotNull($detail);

        self::assertSame([], $detail->imageUrls(3));
    }

    public function test_resolves_a_current_slug(): void
    {
        $venue = DetailVenues::minimal();

        $match = $this->query->resolveSlug(DetailVenues::MINIMAL_SLUG, 'de');

        self::assertNotNull($match);
        self::assertSame($venue->id(), $match->venueId);
        self::assertSame($venue->number(), $match->number);
        self::assertSame(DetailVenues::MINIMAL_SLUG, $match->currentSlug);
        self::assertTrue($match->isCurrent);
        self::assertTrue($match->isPublished);
    }

    public function test_resolves_a_history_slug_to_the_current_one(): void
    {
        $venue = DetailVenues::minimal();
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => 'altes-gartenhaus']);

        $match = $this->query->resolveSlug('altes-gartenhaus', 'de');

        self::assertNotNull($match);
        self::assertSame($venue->id(), $match->venueId);
        self::assertSame(DetailVenues::MINIMAL_SLUG, $match->currentSlug);
        self::assertFalse($match->isCurrent);
        self::assertTrue($match->isPublished);
    }

    public function test_a_published_venue_without_a_town_has_a_detail(): void
    {
        $venue = DetailVenues::inCantonOnly();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertSame('Scheune Nur Kanton', $detail->name);
        self::assertNull($detail->street);
        self::assertNull($detail->zip);
        self::assertNull($detail->lat, 'NULL stays NULL, not 0.0');
        self::assertNull($detail->lng);
        self::assertFalse($detail->hasLocation());
        self::assertEquals(new VenuePlace(null, Canton::ZH, null), $detail->place);
    }

    public function test_the_primary_region_comes_first_and_names_follow_by_name(): void
    {
        $venue = DetailVenues::inCantonOnly(cantonCode: 'sz');
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, 'rule', slug = 'schwyz' FROM regions WHERE slug IN ('schwyz', 'vierwaldstaettersee')",
            ['venue' => $venue->id()],
        );
        $names = $this->connection->fetchAllKeyValue("SELECT slug, name FROM regions WHERE slug IN ('schwyz', 'vierwaldstaettersee')");

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertNotNull($detail->primaryRegion);
        self::assertSame('schwyz', $detail->primaryRegion->slug);
        self::assertSame($names['schwyz'], $detail->primaryRegion->name);
        self::assertSame([$names['schwyz'], $names['vierwaldstaettersee']], $detail->regionNames);
        self::assertSame(['Schwyz', 'Vierwaldstättersee'], $detail->regionNames);

        // The primary leads even when its name sorts last.
        $this->connection->executeStatement('UPDATE venue_regions SET is_primary = FALSE WHERE venue_id = ?', [$venue->id()]);
        $this->connection->executeStatement(
            "UPDATE venue_regions SET is_primary = TRUE WHERE venue_id = ? AND region_id = (SELECT id FROM regions WHERE slug = 'vierwaldstaettersee')",
            [$venue->id()],
        );
        $moved = $this->query->detail($venue->number(), 'de');
        self::assertNotNull($moved);
        self::assertSame('vierwaldstaettersee', $moved->primaryRegion?->slug);
        self::assertSame(['Vierwaldstättersee', 'Schwyz'], $moved->regionNames);
    }

    public function test_a_venue_without_regions_has_no_primary(): void
    {
        $venue = DetailVenues::inCantonOnly();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertNull($detail->primaryRegion);
        self::assertSame([], $detail->regionNames);
    }

    public function test_distances_alone_are_a_location(): void
    {
        $venue = DetailVenues::withoutPlace();
        $venue->changeDistances('0.9', 'Bahnhof', null, null, null, null);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertTrue($detail->hasLocation());
    }

    public function test_an_unpublished_venue_is_matched_but_not_published(): void
    {
        $venue = DetailVenues::minimal();
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => 'altes-gartenhaus']);
        $venue->unpublish();
        $this->em->flush();

        foreach ([DetailVenues::MINIMAL_SLUG, 'altes-gartenhaus'] as $slug) {
            $match = $this->query->resolveSlug($slug, 'de');
            self::assertNotNull($match, $slug);
            self::assertFalse($match->isPublished, $slug);
        }
        self::assertNull($this->query->detail($venue->number(), 'de'));
    }

    public function test_a_venue_without_a_default_translation_counts_as_unpublished(): void
    {
        $venue = VenueFactory::createOne(['town' => DetailVenues::town('Bern')]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'locale' => 'fr', 'slug' => 'maison-sans-allemand']);
        VenueSlugHistoryFactory::createOne(['venue' => $venue, 'slug' => 'ohne-deutsch']);

        $byFrench = $this->query->resolveSlug('maison-sans-allemand', 'fr');
        self::assertNotNull($byFrench);
        self::assertFalse($byFrench->isPublished);

        $byHistory = $this->query->resolveSlug('ohne-deutsch', 'de');
        self::assertNotNull($byHistory);
        self::assertFalse($byHistory->isPublished);
        self::assertNull($this->query->detail($venue->number(), 'de'));
    }

    public function test_an_unknown_slug_gives_null(): void
    {
        DetailVenues::minimal();

        self::assertNull($this->query->resolveSlug('gibt-es-nicht', 'de'));
        self::assertNull($this->query->detail(999_999_999, 'de'));
        self::assertNull($this->query->detail(999_999_999, 'de', includeUnpublished: true));
    }

    public function test_includes_an_unpublished_venue_only_on_request(): void
    {
        $venue = DetailVenues::full($this->em);
        $venue->unpublish();
        $this->em->flush();

        self::assertNull($this->query->detail($venue->number(), 'de'));

        $detail = $this->query->detail($venue->number(), 'de', includeUnpublished: true);
        self::assertNotNull($detail);
        self::assertSame($venue->id(), $detail->id);
        self::assertSame(DetailVenues::FULL_SLUG, $detail->slug);
        self::assertNotSame([], $detail->rooms);
        self::assertNotSame([], $detail->photos);
    }

    public function test_an_unpublished_venue_still_needs_a_translation_in_the_locale_or_the_default(): void
    {
        $venue = VenueFactory::createOne(['town' => DetailVenues::town('Bern')]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'locale' => 'fr', 'slug' => 'maison-sans-allemand']);

        self::assertNull($this->query->detail($venue->number(), 'de', includeUnpublished: true));

        $detail = $this->query->detail($venue->number(), 'fr', includeUnpublished: true);
        self::assertNotNull($detail);
        self::assertSame('maison-sans-allemand', $detail->slug);
    }

    public function test_the_google_place_decides_whether_the_rating_shows(): void
    {
        $venue = DetailVenues::full($this->em);

        $none = $this->query->detail($venue->number(), 'de');
        self::assertNotNull($none);
        self::assertNull($none->googlePlaceId);
        self::assertFalse($none->googleRatingHidden);
        self::assertFalse($none->showsGoogleRating());

        $this->connection->executeStatement("UPDATE venues SET google_place_id = 'ChIJN1t_tDeuEmsRUsoyG83frY4' WHERE id = :id", ['id' => $venue->id()]);
        $set = $this->query->detail($venue->number(), 'de');
        self::assertNotNull($set);
        self::assertSame('ChIJN1t_tDeuEmsRUsoyG83frY4', $set->googlePlaceId);
        self::assertFalse($set->googleRatingHidden);
        self::assertTrue($set->showsGoogleRating());

        $this->connection->executeStatement('UPDATE venues SET google_rating_hidden = TRUE WHERE id = :id', ['id' => $venue->id()]);
        $hidden = $this->query->detail($venue->number(), 'de');
        self::assertNotNull($hidden);
        self::assertSame('ChIJN1t_tDeuEmsRUsoyG83frY4', $hidden->googlePlaceId);
        self::assertTrue($hidden->googleRatingHidden);
        self::assertFalse($hidden->showsGoogleRating());
    }

    public function test_maps_every_field_of_a_full_venue(): void
    {
        $venue = DetailVenues::full($this->em);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertSame($venue->id(), $detail->id);
        self::assertSame($venue->number(), $detail->number);
        self::assertSame('Schloss Seeblick', $detail->name);
        self::assertSame(Package::Premium, $detail->package);
        self::assertSame(Award::BeliebteLocation, $detail->award);
        self::assertSame(DetailVenues::FULL_SLUG, $detail->slug);
        self::assertSame("Erster Absatz über das Schloss.\n\nZweiter Absatz mit dem Park.", $detail->descriptionText());
        self::assertSame('Schloss Seeblick: Hochzeit am See.', $detail->metaDescription);
        self::assertSame('Seestrasse 1', $detail->street);
        self::assertSame('Zürich', $detail->place->townName);
        self::assertSame(Canton::ZH, $detail->place->canton);
        self::assertNull($detail->place->region);
        self::assertSame(50, $detail->capacityMin);
        self::assertSame(300, $detail->capacityMax);
        self::assertEqualsWithDelta(DetailVenues::town('Zürich')->lat(), $detail->lat, 0.0001);
        self::assertFalse($detail->coordinatesFromTown);

        self::assertSame(VenueKind::Castle, $detail->mainKind);
        self::assertTrue($detail->aperoLocation);
        self::assertEquals(new Term(TermGroup::Setting, 'lake'), $detail->mainSetting);
        self::assertSame(
            [
                'kind' => ['castle', 'villa'],
                'setting' => ['lake'],
                'style' => ['romantic'],
                'infrastructure' => ['wifi', 'stage'],
                'surroundings' => ['garden'],
            ],
            array_merge(...array_map(
                static fn (DetailFactGroup $group): array => [$group->group->value => array_map(static fn (Term $term): string => $term->code, $group->terms)],
                $detail->factGroups,
            )),
        );

        self::assertTrue($detail->daylight(), 'derived from the rooms: the hall has daylight (#83)');
        self::assertSame('100 Parkplätze (kostenlos)', $detail->parkingText);

        self::assertCount(3, $detail->distances);
        self::assertSame([Access::Station, Access::Highway, Access::Airport], array_map(static fn ($d) => $d->access, $detail->distances));
        self::assertSame([0.9, 3.2, 12.0], array_map(static fn ($d) => $d->km, $detail->distances));
        self::assertSame(['Zürich Stadelhofen', null, 'Zürich'], array_map(static fn ($d) => $d->name, $detail->distances));

        self::assertTrue($detail->hasContact());
        self::assertTrue($detail->hasPhone);
        self::assertSame('info@seeblick.example', $detail->email);
        self::assertSame('https://seeblick.example', $detail->website);
        self::assertSame('Anna Muster', $detail->contactPerson);

        self::assertSame(['Preisliste', 'Menüvorschläge'], array_map(static fn ($d) => $d->title, $detail->documents));

        self::assertCount(2, $detail->rooms);
        [$hall, $cellar] = $detail->rooms;
        self::assertSame('Rittersaal', $hall->name);
        self::assertSame('Der grosse Saal mit Kronleuchtern.', $hall->description);
        self::assertSame([220, true], [$hall->areaM2, $hall->daylight]);
        self::assertEquals(
            [new DetailSeating(Seating::Banquet, 50, 180), new DetailSeating(Seating::Apero, null, 300)],
            $hall->seatings,
        );
        self::assertEquals(new DetailSeating(Seating::Banquet, 50, 180), $hall->guests(), 'the card shows the banquet range');
        self::assertTrue($hall->hasInfo());
        self::assertTrue($hall->hasFacts());
        self::assertNotNull($hall->photo);
        self::assertSame('Der Rittersaal', $hall->photo->alt);
        self::assertSame('Gewölbekeller', $cellar->name);
        self::assertFalse($cellar->hasInfo());
        self::assertFalse($cellar->hasFacts());
        self::assertNull($cellar->daylight);
        self::assertNull($cellar->guests());
        self::assertNull($cellar->photo);

        self::assertSame(['Aussicht 1', 'Aussicht 2', 'Schloss Seeblick, Bild 3'], array_map(static fn (Picture $p): string => $p->alt, $detail->photos));
        self::assertSame($venue->number(), $detail->photos[0]->venueNumber);
        self::assertSame(1600, $detail->photos[0]->width);
    }

    public function test_town_centre_coordinates_are_flagged(): void
    {
        $venue = DetailVenues::full($this->em);
        $venue->relocate($venue->town(), $venue->zip(), $venue->street(), $venue->lat(), $venue->lng(), coordinatesFromTown: true);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertTrue($detail->coordinatesFromTown);
        self::assertNotNull($detail->lat, 'the coordinates stay; the page decides what to show');
    }

    /** #90: a Gratis venue shows its ideal guest range as a paid one does (D3). */
    public function test_the_ideal_range_is_read_on_a_gratis_venue(): void
    {
        $venue = DetailVenues::minimal();
        $without = $this->query->detail($venue->number(), 'de');
        $venue->changeCapacity(150, 30, 60, 90);
        $this->em->flush();
        $with = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($without);
        self::assertSame(Package::Free, $without->package);
        self::assertNull($without->capacityIdealMin);
        self::assertNull($without->capacityIdealMax);
        self::assertNotNull($with);
        self::assertSame([30, 60, 90, 150], [$with->capacityMin, $with->capacityIdealMin, $with->capacityIdealMax, $with->capacityMax]);
    }

    public function test_a_minimal_venue_has_empty_sections(): void
    {
        $venue = DetailVenues::minimal();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertSame('Ein kleines Gartenhaus.', $detail->descriptionText());
        self::assertNull($detail->description);
        self::assertNull($detail->metaDescription);
        self::assertNull($detail->street);
        self::assertNull($detail->capacityMin);
        self::assertNull($detail->mainKind);
        self::assertFalse($detail->aperoLocation);
        self::assertNull($detail->mainSetting);
        self::assertSame([], $detail->factGroups);
        self::assertFalse($detail->hasFacts());
        self::assertSame([], $detail->distances);
        self::assertFalse($detail->wedding->hasAny());
        self::assertNull($detail->instagram);
        self::assertFalse($detail->hasPhone);
        self::assertFalse($detail->hasContact());
        self::assertSame([], $detail->documents);
        self::assertSame([], $detail->rooms);
        self::assertNull($detail->daylight());
        self::assertSame([], $detail->photos);
    }

    public function test_the_art_row_leads_with_the_haupt_art_then_the_further_kinds_in_vocabulary_order(): void
    {
        // Villa comes after hall and hotel in the vocabulary; the terms are written against its order.
        $venue = DetailVenues::minimal(mainKind: VenueKind::Villa);
        foreach (['hotel', 'hall'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Kind, $code)->create(['venue' => $venue]);
        }
        foreach (['vintage', 'rustic'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Style, $code)->create(['venue' => $venue]);
        }

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertSame(VenueKind::Villa, $detail->mainKind);
        self::assertSame(
            ['kind' => ['villa', 'hall', 'hotel'], 'style' => ['rustic', 'vintage']],
            array_merge(...array_map(
                static fn (DetailFactGroup $group): array => [$group->group->value => array_map(static fn (Term $term): string => $term->code, $group->terms)],
                $detail->factGroups,
            )),
        );
    }

    public function test_a_haupt_art_alone_is_the_art_row(): void
    {
        $venue = DetailVenues::minimal(mainKind: VenueKind::Ship);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertEquals([new DetailFactGroup(TermGroup::Kind, [new Term(TermGroup::Kind, 'ship')])], $detail->factGroups);
        self::assertTrue($detail->hasFacts());
    }

    public function test_an_apero_location_alone_has_facts(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changeAperoLocation(true);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertTrue($detail->aperoLocation);
        self::assertSame([], $detail->factGroups);
        self::assertTrue($detail->hasFacts());
    }

    public function test_maps_every_wedding_fact_of_a_full_venue(): void
    {
        $venue = DetailVenues::full($this->em);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        $wedding = $detail->wedding;
        self::assertTrue($wedding->hasAny());
        self::assertSame([PriceLevel::Medium, 1500], [$wedding->priceLevel, $wedding->capacityStanding]);
        self::assertSame([PartyAllowed::Limited, true, '02:00'], [$wedding->party, $wedding->hasCurfew, $wedding->curfewAt]);
        self::assertSame(['Romantisch am Wasser', 'Musik im Saal bis 2 Uhr.'], [$wedding->ambience, $wedding->partyNote]);
        self::assertSame(Catering::InHouseOrOwn, $wedding->catering);
        self::assertSame([null, null, null, null], [$wedding->corkage, $wedding->overnightRooms, $wedding->parkingSpaces, $wedding->parkingFree]);
        $codes = static fn (array $terms): array => array_map(static fn (Term $term): string => $term->code, $terms);
        self::assertSame(['free_ceremony'], $codes($wedding->ceremony));
        self::assertSame(['dance_floor'], $codes($wedding->amenities));
        self::assertSame(['vegetarian', 'gluten_free'], $codes($wedding->dining), 'position order, not insertion order');
        self::assertSame(['exclusive'], $codes($wedding->usage));
        self::assertSame(['de', 'en'], $codes($wedding->languages));
        self::assertSame('https://www.instagram.com/schloss.seeblick', $detail->instagram);

        self::assertSame(
            [TermGroup::Kind, TermGroup::Setting, TermGroup::Style, TermGroup::Infrastructure, TermGroup::Surroundings],
            array_map(static fn (DetailFactGroup $group): TermGroup => $group->group, $detail->factGroups),
            'the owner groups stay out of the fact lists',
        );
    }

    public function test_a_venue_with_only_instagram_has_a_contact_section(): void
    {
        $venue = DetailVenues::minimal();
        // A paid package shows Instagram (#71); a Gratis profile has no Kontakt at all.
        $venue->changePackage(Package::Standard, null);
        $venue->changeInstagram('https://www.instagram.com/gartenhaus');
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertTrue($detail->hasContact());
        self::assertFalse($detail->wedding->hasAny(), 'Instagram belongs to Kontakt');
    }

    public function test_no_curfew_alone_is_a_known_fact(): void
    {
        $venue = DetailVenues::minimal();
        $venue->describePartyRules(null, false, null, null);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertFalse($detail->wedding->hasCurfew);
        self::assertTrue($detail->wedding->hasAny());
    }

    public function test_phone_is_read_separately(): void
    {
        $full = DetailVenues::full($this->em);
        $minimal = DetailVenues::minimal();

        self::assertSame(DetailVenues::FULL_PHONE, $this->query->phone($full->id()));
        self::assertNull($this->query->phone($minimal->id()));
        self::assertNull($this->query->phone('abc'));
    }

    public function test_query_count(): void
    {
        $venue = DetailVenues::full($this->em);
        $holder = self::getContainer()->get('doctrine.debug_data_holder');
        self::assertInstanceOf(BacktraceDebugDataHolder::class, $holder);

        $holder->reset();
        $this->query->resolveSlug(DetailVenues::FULL_SLUG, 'de');
        self::assertCount(1, $holder->getData()['default'] ?? []);

        $holder->reset();
        self::assertNotNull($this->query->detail($venue->number(), 'de'));
        self::assertCount(3, $holder->getData()['default'] ?? []);

        $holder->reset();
        self::assertNotNull($this->query->detail($venue->number(), 'de', includeUnpublished: true));
        self::assertCount(3, $holder->getData()['default'] ?? []);
    }

    /**
     * @return iterable<string, array{Package, list<string>, list<string>, bool}> package, photo alts, document titles, shows the paid fields
     */
    public static function packages(): iterable
    {
        yield 'Gratis' => [Package::Free, ['Bild 1'], [], false];
        yield 'Standard' => [Package::Standard, ['Bild 1', 'Bild 2', 'Bild 3', 'Bild 4'], ['Dok 1', 'Dok 2', 'Dok 3'], true];
        yield 'Premium' => [Package::Premium, ['Bild 1', 'Bild 2', 'Bild 3', 'Bild 4'], ['Dok 1', 'Dok 2', 'Dok 3', 'Dok 4'], true];
    }

    /**
     * S19 (#71): the read model cuts what the package hides, once, for every reader of VenueDetail.
     *
     * @param list<string> $photos
     * @param list<string> $documents
     */
    #[DataProvider('packages')]
    public function test_the_package_decides_what_the_detail_holds(Package $package, array $photos, array $documents, bool $paid): void
    {
        $venue = $this->packagedVenue($package);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertSame($package, $detail->package);
        self::assertSame($photos, array_map(static fn (Picture $p): string => $p->alt, $detail->photos), 'position order, cover first');
        self::assertSame($documents, array_map(static fn (DetailDocument $d): string => $d->title, $detail->documents));
        self::assertSame($paid ? ['Saal', 'Keller'] : [], array_map(static fn (DetailRoom $r): string => $r->name, $detail->rooms));
        foreach ($detail->rooms as $room) {
            self::assertNotNull($room->photo, $room->name);
        }
        self::assertSame($paid, $detail->hasPhone);
        self::assertSame($paid ? 'info@probe.example' : null, $detail->email);
        self::assertSame($paid ? 'https://probe.example' : null, $detail->website);
        self::assertSame($paid ? 'https://www.instagram.com/probe.ort' : null, $detail->instagram);
        self::assertSame($paid ? 'Erika Probe' : null, $detail->contactPerson);
        self::assertSame($paid, $detail->hasContact());
        self::assertSame($paid ? 'ChIJN1t_tDeuEmsRUsoyG83frY4' : null, $detail->googlePlaceId);
        $codes = static fn (array $terms): array => array_map(static fn (Term $term): string => $term->code, $terms);
        self::assertSame($paid ? ['de'] : [], $codes($detail->wedding->languages));
        $amenities = $codes($detail->wedding->amenities);
        sort($amenities);
        self::assertSame($paid ? ['corkage', 'dance_floor'] : ['dance_floor'], $amenities, 'only Zapfengeld is a Standard field among the amenities');
        self::assertTrue($detail->acceptsInquiries, 'the inquiry form stays on every profile');

        self::assertSame($paid ? '+41441234567' : null, $this->query->phone($venue->id()));
    }

    /**
     * @return iterable<string, array{Package, bool, list<string>, list<string>, ?string, bool}> package, shows prices, package titles, partner names, video URL, highlight
     */
    public static function contentPackages(): iterable
    {
        yield 'Gratis' => [Package::Free, false, [], [], null, false];
        yield 'Standard' => [Package::Standard, true, ['Ganztag'], ['Foto Muster', 'DJ Beat', 'Blumen Rot'], null, false];
        yield 'Premium' => [Package::Premium, true, ['Ganztag', 'Abendpaket', 'Brunch'], ['Foto Muster', 'DJ Beat', 'Blumen Rot', 'Pfarrerin Wort'], 'https://vimeo.com/76979871', true];
    }

    /**
     * #77: prices, Preisniveau, Hochzeitspakete, partners and video follow the package (S19, R-8); the
     * three answers show for every package. Lists come in position order, cut to the package's limit.
     *
     * @param list<string> $packageTitles
     * @param list<string> $partnerNames
     */
    #[DataProvider('contentPackages')]
    public function test_the_package_decides_prices_packages_partners_and_video(Package $package, bool $showsPrices, array $packageTitles, array $partnerNames, ?string $video, bool $highlight): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        DetailVenues::withPricesAndLists($this->em, $venue);
        $this->connection->insert('venue_wedding_packages', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => 3, 'title' => 'Brunch', 'price_rappen' => 6_000, 'price_unit' => 'per_guest']);
        foreach ([[4, 'officiant', 'Pfarrerin Wort'], [3, 'flowers_decor', 'Blumen Rot']] as [$position, $category, $name]) {
            $this->connection->insert('venue_partners', ['id' => EntityId::generate(), 'venue_id' => $venue->id(), 'position' => $position, 'category' => $category, 'name' => $name]);
        }

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertEquals($showsPrices ? new DetailPrices(1_500, 4_000, 145, 5_000) : null, $detail->prices, 'whole francs');
        self::assertSame($showsPrices ? PriceLevel::Medium : null, $detail->wedding->priceLevel, 'the Preisniveau is a price (D1)');
        self::assertSame($packageTitles, array_map(static fn (DetailWeddingPackage $p): string => $p->title, $detail->weddingPackages));
        self::assertSame($partnerNames, array_map(static fn (DetailPartner $p): string => $p->name, $detail->partners));
        self::assertSame($video, $detail->video?->url());
        self::assertSame($highlight, $detail->highlightsWeddingPackages);
        self::assertEquals(new DetailStory('Der Blick über den See.', 'Am Steg', null), $detail->story);
        if ([] !== $detail->weddingPackages) {
            self::assertEquals(new DetailWeddingPackage('Ganztag', 185, PriceUnit::PerGuest, "Apéro\nMenü", 40), $detail->weddingPackages[0]);
        }
        if ([] !== $detail->partners) {
            self::assertEquals(new DetailPartner(PartnerCategory::Photography, 'Foto Muster', 'https://foto.example'), $detail->partners[0]);
            self::assertEquals(new DetailPartner(PartnerCategory::Dj, 'DJ Beat', null), $detail->partners[1]);
        }
        if (Package::Premium === $package) {
            self::assertEquals(new DetailWeddingPackage('Abendpaket', 12_500, PriceUnit::Flat, null, null), $detail->weddingPackages[1]);
        }
    }

    /**
     * @return iterable<string, array{Package, bool}>
     */
    public static function faqPackages(): iterable
    {
        yield 'Gratis' => [Package::Free, false];
        yield 'Standard' => [Package::Standard, true];
        yield 'Premium' => [Package::Premium, true];
    }

    /** The venue's own FAQ entries come in position order, as stored, and only where the package shows the FAQ. */
    #[DataProvider('faqPackages')]
    public function test_the_own_faq_entries_come_in_position_order_where_the_package_shows_the_faq(Package $package, bool $shown): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        $this->em->flush();
        DetailVenues::withFaqEntries($this->em, $venue);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertEquals(
            $shown ? [new DetailFaqEntry('Gibt es Parkplätze?', "Ja, 40 vor dem Haus.\nSie sind gratis."), new DetailFaqEntry('Dürfen Hunde mit?', 'Ja, an der Leine.')] : [],
            $detail->faqEntries,
        );
    }

    public function test_a_stored_video_link_that_no_longer_parses_is_no_video(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Premium, null);
        $this->em->flush();
        // chk_venues_video_url allows any number of Vimeo digits, VideoLink at most 20.
        $this->connection->executeStatement("UPDATE venues SET video_url = 'https://vimeo.com/123456789012345678901' WHERE id = ?", [$venue->id()]);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertNull($detail->video);
    }

    public function test_a_venue_without_prices_or_answers_holds_empty_values(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Premium, null);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertNotNull($detail->prices);
        self::assertFalse($detail->prices->hasAny());
        self::assertSame([], $detail->weddingPackages);
        self::assertSame([], $detail->partners);
        self::assertNull($detail->video);
        self::assertFalse($detail->story->hasAny());
        self::assertTrue($detail->highlightsWeddingPackages);
    }

    public function test_a_standard_profile_shows_the_first_25_photos_cover_first(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Standard, null);
        $this->em->flush();
        // Inserted last position first, so the order comes from the position, not the insertion.
        for ($position = 26; $position >= 1; --$position) {
            $photo = VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position]);
            VenuePhotoTranslationFactory::createOne(['photo' => $photo, 'alt' => 1 === $position ? 'Titelbild' : 'Bild '.$position]);
        }

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        $alts = array_map(static fn (Picture $p): string => $p->alt, $detail->photos);
        self::assertCount(25, $alts);
        self::assertSame('Titelbild', $alts[0]);
        self::assertSame('Bild 25', $alts[24]);
        self::assertNotContains('Bild 26', $alts);
    }

    /**
     * @return iterable<string, array{Package, bool}> package, shows the "Standard" fields
     */
    public static function ausstattungPackages(): iterable
    {
        yield 'Gratis' => [Package::Free, false];
        yield 'Standard' => [Package::Standard, true];
        yield 'Premium' => [Package::Premium, true];
    }

    /**
     * #79 (R-14): the new Ausstattung fields reach the detail, and the "Standard" ones among them (the table shapes,
     * candles, fireworks, confetti, the drinks flat rate, the external caterer's fee, the offer) only from Standard.
     * The others (Live-Band, Paar und Service, the hotel, "verlängerbar") show on every package.
     */
    #[DataProvider('ausstattungPackages')]
    public function test_the_package_decides_which_ausstattung_fields_the_detail_holds(Package $package, bool $standard): void
    {
        $venue = $this->ausstattungVenue($package);
        $this->offer($venue, 'Im Winter 10 % Rabatt.', 'CURRENT_DATE - 30', 'CURRENT_DATE + 30');

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        $codes = static fn (array $terms): array => array_map(static fn (Term $term): string => $term->code, $terms);
        $wedding = $detail->wedding;
        self::assertSame($standard ? ['round_tables', 'long_table'] : [], $codes($wedding->tableShapes), 'a Standard group, position order');
        self::assertSame($standard ? ['live_band', 'candles', 'confetti'] : ['live_band'], $codes($wedding->rules));
        self::assertSame(['changing_room', 'coordinator'], $codes($wedding->services));
        self::assertSame($standard ? ['vegetarian', 'drinks_flat_rate'] : ['vegetarian'], $codes($wedding->dining));
        self::assertTrue($wedding->curfewExtendable);
        self::assertSame(2.5, $wedding->hotelNearbyKm);

        if (Package::Free === $package) {
            self::assertNull($detail->prices, 'Gratis shows no prices at all');
            self::assertNull($detail->offer);

            return;
        }
        self::assertEquals(new DetailPrices(null, null, 145, null, 800), $detail->prices, 'the fee in whole francs');
        self::assertNotNull($detail->offer);
        self::assertSame('Im Winter 10 % Rabatt.', $detail->offer->text);
        $today = new \DateTimeImmutable('today');
        self::assertSame($today->modify('-30 days')->format('Y-m-d'), $detail->offer->from?->format('Y-m-d'));
        self::assertSame($today->modify('+30 days')->format('Y-m-d'), $detail->offer->until?->format('Y-m-d'));
    }

    /**
     * #83: catering, the rooms on site and parking show on every package; Zapfengeld is a "Standard" field, its amount
     * gated with its tick `amenity.corkage` (STANDARD_FIELD_TERMS), so neither shows on Gratis.
     */
    #[DataProvider('ausstattungPackages')]
    public function test_the_package_decides_whether_the_corkage_shows_beside_its_tick(Package $package, bool $standard): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        DetailVenues::withFormCleanup($this->em, $venue, false);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        $wedding = $detail->wedding;
        $amenities = array_map(static fn (Term $term): string => $term->code, $wedding->amenities);
        self::assertSame($standard ? 15 : null, $wedding->corkage, 'whole francs per bottle');
        self::assertSame($standard, \in_array('corkage', $amenities, true));
        self::assertSame(Catering::InHouseOrOwn, $wedding->catering);
        self::assertSame([12, 40, false], [$wedding->overnightRooms, $wedding->parkingSpaces, $wedding->parkingFree]);
        self::assertContains('overnight', $amenities);
        self::assertContains('parking', $amenities);
        self::assertTrue($wedding->hasAny());
    }

    public function test_a_corkage_of_zero_is_a_known_amount(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Standard, null);
        $venue->describeCatering(Catering::OwnOnly, 0);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertSame(0, $detail?->wedding->corkage);
        self::assertSame(Catering::OwnOnly, $detail->wedding->catering);
    }

    public function test_a_room_without_banquet_shows_its_apero_maximum(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Standard, null);
        $this->em->flush();
        $room = RoomFactory::new()->withSeating(Seating::Apero, null, 120)->create(['venue' => $venue, 'position' => 1, 'areaM2' => null, 'daylight' => false]);
        RoomTranslationFactory::createOne(['room' => $room, 'name' => 'Terrasse']);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        [$terrace] = $detail->rooms;
        self::assertEquals(new DetailSeating(Seating::Apero, null, 120), $terrace->guests());
        self::assertFalse($terrace->daylight);
        self::assertTrue($terrace->hasFacts(), 'a known "no daylight" is a fact');
        self::assertFalse($detail->daylight());
    }

    /**
     * CHF 0 is a known fee (the page says "Keine Gebühr"); an empty field is no fee row at all.
     */
    public function test_a_fee_of_zero_is_a_known_fee_and_no_fee_is_null(): void
    {
        $venue = $this->ausstattungVenue(Package::Standard);
        $venue->changePrices(null, null, 14_500, null, null, 0);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');
        self::assertSame(0, $detail?->prices?->externalCatererFee);

        $venue->changePrices(null, null, 14_500, null, null, null);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');
        self::assertNotNull($detail?->prices);
        self::assertNull($detail->prices->externalCatererFee);
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string, bool}> text, offer_from SQL, offer_until SQL, shown
     */
    public static function offers(): iterable
    {
        yield 'open-ended' => ['Freitags 15 % günstiger', null, null, true];
        yield 'ends today' => ['Freitags 15 % günstiger', null, 'CURRENT_DATE', true];
        yield 'starts later' => ['Freitags 15 % günstiger', 'CURRENT_DATE + 10', 'CURRENT_DATE + 40', true];
        yield 'ended yesterday' => ['Freitags 15 % günstiger', 'CURRENT_DATE - 60', 'CURRENT_DATE - 1', false];
        yield 'long over' => ['Freitags 15 % günstiger', null, "DATE '2020-03-31'", false];
        yield 'a period without a text' => [null, null, 'CURRENT_DATE + 10', false];
    }

    /**
     * D12: the offer shows from Standard when it has a text and `offer_until` is NULL or today or later.
     */
    #[DataProvider('offers')]
    public function test_an_offer_shows_while_it_has_a_text_and_has_not_ended(?string $text, ?string $from, ?string $until, bool $shown): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Standard, null);
        $this->em->flush();
        $this->offer($venue, $text, $from, $until);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertSame($shown ? $text : null, $detail->offer?->text);
    }

    public function test_the_offer_text_comes_from_the_page_locale_row(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Premium, null);
        $this->em->flush();
        $this->offer($venue, 'Im Winter günstiger.', null, null);
        VenueTranslationFactory::createOne(['venue' => $venue, 'locale' => 'fr', 'slug' => 'gartenhaus-fr', 'summary' => 'Un petit pavillon.']);

        self::assertSame('Im Winter günstiger.', $this->query->detail($venue->number(), 'de')?->offer?->text);
        self::assertNull($this->query->detail($venue->number(), 'fr')?->offer, 'the fr row has no offer text, and the row is not mixed with de');
    }

    #[DataProvider('reportDays')]
    public function test_a_venue_is_recommended_while_a_report_about_it_is_published(?string $publishedOn, bool $recommended): void
    {
        $venue = DetailVenues::minimal();
        DetailVenues::minimal('andere-location', 'Andere Location');
        ExpertReports::insert($this->connection, $venue, $publishedOn);

        self::assertSame($recommended, $this->query->detail($venue->number(), 'de')?->expertRecommended);
        self::assertSame($recommended, $this->query->detail($venue->number(), 'de', includeUnpublished: true)?->expertRecommended);
    }

    /**
     * The query's clock stands at 30 October 2026.
     *
     * @return iterable<string, array{?string, bool}>
     */
    public static function reportDays(): iterable
    {
        yield 'today' => ['2026-10-30', true];
        yield 'tomorrow' => ['2026-10-31', false];
        yield 'a draft' => [null, false];
    }

    public function test_verlaengerbar_is_no_fact_without_a_curfew(): void
    {
        $venue = DetailVenues::minimal();
        $venue->describePartyRules(PartyAllowed::Yes, false, null, null);
        $this->em->flush();
        // chk_venues_curfew_extendable allows FALSE beside any has_curfew; only TRUE needs a curfew.
        $this->connection->executeStatement('UPDATE venues SET curfew_extendable = FALSE WHERE id = ?', [$venue->id()]);

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertNull($detail->wedding->curfewExtendable);
    }

    /**
     * A minimal venue with every #79 field: two table shapes, Live-Band, candles and confetti, two services, the drinks
     * flat rate beside a vegetarian menu, a menu price with an external caterer's fee of CHF 800, a hotel 2.5 km away,
     * an extendable curfew, and billing details that no reader may see. Terms inserted out of position order.
     */
    private function ausstattungVenue(Package $package): Venue
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        $venue->changePrices(null, null, 14_500, null, null, 80_000);
        $venue->describeOvernight('2.5');
        $venue->describePartyRules(PartyAllowed::Limited, true, new \DateTimeImmutable('1970-01-01 02:00:00'), true);
        $venue->changeBilling('Gartenhaus Minimal AG', "Gartenhaus Minimal AG\nPostfach 12");
        $this->em->flush();

        foreach ([
            [TermGroup::TableShape, 'long_table'], [TermGroup::TableShape, 'round_tables'],
            [TermGroup::Rules, 'confetti'], [TermGroup::Rules, 'candles'], [TermGroup::Rules, 'live_band'],
            [TermGroup::Service, 'coordinator'], [TermGroup::Service, 'changing_room'],
            [TermGroup::Dining, 'drinks_flat_rate'], [TermGroup::Dining, 'vegetarian'],
        ] as [$group, $code]) {
            VenueTermFactory::new()->term($group, $code)->create(['venue' => $venue]);
        }

        return $venue;
    }

    /**
     * Sets the offer in SQL, so the dates can be relative to the database's CURRENT_DATE.
     */
    private function offer(Venue $venue, ?string $text, ?string $fromSql, ?string $untilSql): void
    {
        $this->connection->executeStatement(
            \sprintf('UPDATE venues SET offer_from = %s, offer_until = %s WHERE id = ?', $fromSql ?? 'NULL', $untilSql ?? 'NULL'),
            [$venue->id()],
        );
        $this->connection->executeStatement("UPDATE venue_translations SET offer_text = ? WHERE venue_id = ? AND locale = 'de'", [$text, $venue->id()]);
    }

    /**
     * One venue shape for every package: 4 gallery photos, 2 rooms with a photo each, 4 documents,
     * contact, Instagram, a Google place, a language, Zapfengeld and one other amenity.
     */
    private function packagedVenue(Package $package): Venue
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage($package, null);
        $venue->changeContact('+41441234567', 'info@probe.example', 'https://probe.example', 'Erika Probe');
        $venue->changeInstagram('https://www.instagram.com/probe.ort');
        $venue->changeGooglePlace('ChIJN1t_tDeuEmsRUsoyG83frY4', false);
        $this->em->flush();

        VenueTermFactory::new()->term(TermGroup::Language, 'de')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Amenity, 'corkage')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Amenity, 'dance_floor')->create(['venue' => $venue]);

        // Inserted last position first, so the order comes from the position, not the insertion.
        foreach ([4, 3, 2, 1] as $position) {
            $photo = VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position]);
            VenuePhotoTranslationFactory::createOne(['photo' => $photo, 'alt' => 'Bild '.$position]);
            $document = VenueDocumentFactory::createOne(['venue' => $venue, 'position' => $position]);
            VenueDocumentTranslationFactory::createOne(['document' => $document, 'title' => 'Dok '.$position]);
        }
        foreach (['Saal', 'Keller'] as $i => $name) {
            $room = RoomFactory::createOne(['venue' => $venue, 'position' => $i + 1]);
            RoomTranslationFactory::createOne(['room' => $room, 'name' => $name]);
            VenuePhotoFactory::createOne(['venue' => $venue, 'room' => $room, 'position' => 1]);
        }

        return $venue;
    }

    /**
     * #96: the own words for «Besondere Location» are on every package, the further languages are a paid field like the
     * fixed ones; both come with the venue query.
     *
     * @param list<string> $photos
     * @param list<string> $documents
     */
    #[DataProvider('packages')]
    public function test_the_custom_kind_is_on_every_package_and_the_further_languages_on_the_paid_ones(Package $package, array $photos, array $documents, bool $paid): void
    {
        $venue = DetailVenues::withContactExtras($this->em, DetailVenues::minimal());
        $venue->changePackage($package, null);
        $this->em->flush();

        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertSame(VenueKind::Special, $detail->mainKind, 'the fixed kind stays for meta description and filters');
        self::assertSame(DetailVenues::CUSTOM_KIND, $detail->customKind);
        self::assertSame($paid ? DetailVenues::LANGUAGES_OTHER : null, $detail->wedding->languagesOther);
        self::assertSame($paid, $detail->wedding->hasAny(), 'the text alone makes the section show');
    }

    public function test_a_custom_kind_left_beside_another_main_kind_is_not_read(): void
    {
        $venue = DetailVenues::withContactExtras($this->em, DetailVenues::minimal());
        $venue->changeMainKind(VenueKind::Castle);
        $this->em->flush();

        self::assertNull($this->query->detail($venue->number(), 'de')?->customKind);
    }

    /**
     * #96: the photo of the hosts is on every package; it opens no contact data on a Gratis profile.
     *
     * @param list<string> $photos
     * @param list<string> $documents
     */
    #[DataProvider('packages')]
    public function test_the_hosts_photo_is_on_every_package(Package $package, array $photos, array $documents, bool $paid): void
    {
        $venue = $this->packagedVenue($package);
        self::assertNull($this->query->detail($venue->number(), 'de')?->hostsPhoto);

        DetailVenues::withHostsPhoto($this->em, $venue);
        $detail = $this->query->detail($venue->number(), 'de');

        self::assertNotNull($detail);
        self::assertSame(DetailVenues::HOSTS_PHOTO_ID, $detail->hostsPhoto?->photoId);
        self::assertSame('Gastgeber von '.$venue->name(), $detail->hostsPhoto->alt);
        self::assertSame($paid, $detail->hasContact());
        self::assertTrue($detail->showsContactSection());
    }
}
