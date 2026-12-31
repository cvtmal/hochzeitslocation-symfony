<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueFactory;
use App\Geo\Entity\Canton;
use App\Geo\Entity\Town;
use App\Media\ValueObject\GeneratedImage;
use App\Media\ValueObject\ImageFormat;
use App\Media\ValueObject\ImageVariants;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Venues\Entity\Room;
use App\Venues\Entity\RoomTranslation;
use App\Venues\Entity\TaxonomyTerm;
use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueDocument;
use App\Venues\Entity\VenueDocumentTranslation;
use App\Venues\Entity\VenuePhoto;
use App\Venues\Entity\VenuePhotoTranslation;
use App\Venues\Entity\VenueRatingHighlight;
use App\Venues\Entity\VenueReview;
use App\Venues\Entity\VenueSlugHistory;
use App\Venues\Entity\VenueTerm;
use App\Venues\Entity\VenueTranslation;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\RatingHighlight;
use App\Venues\ValueObject\ReviewerRole;
use App\Venues\ValueObject\Seating;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * The Venues mapping against the real schema: the values the database generates are read
 * back, and the composite term key round-trips. Each test runs in a rolled-back transaction.
 */
final class VenueMappingTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->em->getConnection()->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->getConnection()->rollBack();
        parent::tearDown();
    }

    public function test_number_is_assigned_by_the_database_on_flush(): void
    {
        $first = $this->venue('Testhaus Eins');
        $second = $this->venue('Testhaus Zwei');
        $this->em->flush();

        self::assertGreaterThan(0, $first->number());
        self::assertGreaterThan($first->number(), $second->number());
    }

    public function test_venue_term_round_trips_its_taxonomy_term(): void
    {
        $venue = $this->venue('Testhaus Drei');
        $lake = $this->em->find(TaxonomyTerm::class, ['termGroup' => TermGroup::Setting, 'code' => 'lake']);
        self::assertInstanceOf(TaxonomyTerm::class, $lake);
        $this->em->persist(new VenueTerm($venue, $lake, true));
        $this->em->flush();
        $this->em->clear();

        $loaded = $this->em->getRepository(VenueTerm::class)->findOneBy(['venue' => $venue->id()]);
        self::assertInstanceOf(VenueTerm::class, $loaded);
        self::assertSame(TermGroup::Setting, $loaded->term()->termGroup());
        self::assertSame('lake', $loaded->term()->code());
        self::assertSame(2, $loaded->term()->position());
        self::assertNull($loaded->term()->primaryPosition());
        self::assertTrue($loaded->isMain());
    }

    public function test_full_venue_graph_round_trips(): void
    {
        $venue = $this->venue('Testhaus Vier');
        $venue->changePackage(Package::Standard, Award::Empfehlung);
        $venue->changeContact('+41441234567', 'info@example.ch', 'https://example.ch', 'Frau Muster');
        $venue->changeDistances('1.5', 'Stäfa', '12.0', 'A3', null, null);
        $venue->describeCatering(Catering::FixedPartner, 1_500);
        $venue->changeOvernightRooms(12);
        $venue->describeParking(40, true);
        $venue->summariseRooms(1, 180);
        $venue->changePriceLevel(PriceLevel::Exclusive);
        $venue->changeStandingCapacity(180);
        $venue->describePartyRules(PartyAllowed::Limited, true, new \DateTimeImmutable('1970-01-01 02:30:00'), null);
        $venue->changeInstagram('https://www.instagram.com/testhaus.vier');
        $venue->changeContactSalutation(ContactSalutation::Ms);
        $venue->changeTeamNote('Bitte zuerst anrufen.');
        $hostsPhoto = new GeneratedImage(1200, 800, '#aabbcc', new ImageVariants([360], [ImageFormat::Jpeg]));
        $venue->changeHostsPhoto('0199a1b2-0000-7000-8000-000000000096', $hostsPhoto, 'cms/4/hosts/abc.jpg');

        $translation = new VenueTranslation($venue, 'de', 'testhaus-vier-mapping', 'Kurz.', 'Lang.', 'Meta.', 'Parkplätze vor dem Haus.');
        $translation->describeWedding('Romantisch am See', 'Musik bis 2 Uhr.');
        $translation->changeCustomKind('Zirkuszelt');
        $translation->changeLanguagesOther('Portugiesisch, Kroatisch');

        $room = new Room($venue, 1, 180, true);
        $room->offerSeating(Seating::Banquet, 20, 100);
        $room->offerSeating(Seating::Apero, null, 150);
        $document = new VenueDocument($venue, 1, 'demo/testhaus-vier/1.pdf', 2048);
        $photo = new VenuePhoto($venue, $room, 1, 'demo/testhaus-vier/saal.jpg', new GeneratedImage(2400, 1600, '#8a7f70', new ImageVariants([360, 640, 960, 1280, 1920], [ImageFormat::Avif, ImageFormat::Webp, ImageFormat::Jpeg])));
        $kind = $this->em->find(TaxonomyTerm::class, ['termGroup' => TermGroup::Kind, 'code' => 'villa']);
        $setting = $this->em->find(TaxonomyTerm::class, ['termGroup' => TermGroup::Setting, 'code' => 'lake']);
        self::assertInstanceOf(TaxonomyTerm::class, $kind);
        self::assertInstanceOf(TaxonomyTerm::class, $setting);

        foreach ([
            $translation,
            new VenueSlugHistory($venue, 'de', 'testhaus-4-mapping'),
            new VenueTerm($venue, $kind, false),
            new VenueTerm($venue, $setting, true),
            new VenueRatingHighlight($venue, 1, RatingHighlight::Location),
            new VenueReview($venue, 'de', 'Anna', ReviewerRole::OrganiserF, new \DateTimeImmutable('2026-03-15'), 'Sehr schön.'),
            $room,
            new RoomTranslation($room, 'de', 'Saal'),
            $document,
            new VenueDocumentTranslation($document, 'de', 'Preisliste'),
            $photo,
            new VenuePhotoTranslation($photo, 'de', 'Der Saal'),
        ] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
        self::assertSame(2, $venue->packageRank());
        $this->em->clear();

        $loaded = $this->em->find(Venue::class, $venue->id());
        self::assertInstanceOf(Venue::class, $loaded);
        self::assertSame($venue->number(), $loaded->number());
        self::assertSame([Package::Standard, Award::Empfehlung], [$loaded->package(), $loaded->award()]);
        self::assertSame(2, $loaded->packageRank());
        self::assertSame(VenueStatus::Published, $loaded->status());
        self::assertSame([Catering::FixedPartner, 1_500, 12, 40, true], [$loaded->catering(), $loaded->corkageRappen(), $loaded->overnightRooms(), $loaded->parkingSpaces(), $loaded->parkingFree()]);
        self::assertSame(1.5, $loaded->distanceStationKm());
        self::assertSame([1, 180], [$loaded->roomCount(), $loaded->largestRoomM2()]);
        self::assertSame('zh', $loaded->canton()?->code());
        self::assertSame(PriceLevel::Exclusive, $loaded->priceLevel());
        self::assertSame(180, $loaded->capacityStanding());
        self::assertSame(PartyAllowed::Limited, $loaded->party());
        self::assertTrue($loaded->hasCurfew());
        self::assertSame('02:30', $loaded->curfewAt()?->format('H:i'));
        self::assertSame('https://www.instagram.com/testhaus.vier', $loaded->instagram());
        self::assertSame(ContactSalutation::Ms, $loaded->contactSalutation());
        self::assertSame('Bitte zuerst anrufen.', $loaded->teamNote());
        self::assertEquals($hostsPhoto, $loaded->hostsPhoto());
        self::assertSame('0199a1b2-0000-7000-8000-000000000096', $loaded->hostsPhotoId());
        self::assertSame('cms/4/hosts/abc.jpg', $loaded->hostsPhotoOriginal());

        $loadedTranslation = $this->em->getRepository(VenueTranslation::class)->findOneBy(['venue' => $loaded]);
        self::assertInstanceOf(VenueTranslation::class, $loadedTranslation);
        self::assertSame('Romantisch am See', $loadedTranslation->ambience());
        self::assertSame('Zirkuszelt', $loadedTranslation->customKind());
        self::assertSame('Portugiesisch, Kroatisch', $loadedTranslation->languagesOther());
        self::assertSame('Musik bis 2 Uhr.', $loadedTranslation->partyNote());

        $terms = $this->em->getRepository(VenueTerm::class)->findBy(['venue' => $loaded]);
        self::assertCount(2, $terms);
        foreach ($terms as $term) {
            // The main setting is a main term; a kind term never is (the Haupt-Art is `venues.main_kind`).
            self::assertSame(TermGroup::Setting === $term->termGroup(), $term->isMain());
            self::assertSame($term->termGroup(), $term->term()->termGroup());
            self::assertSame($term->termCode(), $term->term()->code());
        }

        $loadedRoom = $this->em->getRepository(Room::class)->findOneBy(['venue' => $loaded]);
        self::assertInstanceOf(Room::class, $loadedRoom);
        self::assertSame([180, true], [$loadedRoom->areaM2(), $loadedRoom->daylight()]);
        self::assertSame([20, 100], [$loadedRoom->seatingMin(Seating::Banquet), $loadedRoom->seatingMax(Seating::Banquet)]);
        self::assertSame([null, 150], [$loadedRoom->seatingMin(Seating::Apero), $loadedRoom->seatingMax(Seating::Apero)]);

        $review = $this->em->getRepository(VenueReview::class)->findOneBy(['venue' => $loaded]);
        self::assertInstanceOf(VenueReview::class, $review);
        self::assertSame(ReviewerRole::OrganiserF, $review->role());
        self::assertSame('2026-03-01', $review->reviewedMonth()->format('Y-m-d'));

        $highlight = $this->em->getRepository(VenueRatingHighlight::class)->findOneBy(['venue' => $loaded]);
        self::assertInstanceOf(VenueRatingHighlight::class, $highlight);
        self::assertSame(RatingHighlight::Location, $highlight->code());

        $loadedPhoto = $this->em->getRepository(VenuePhoto::class)->findOneBy(['venue' => $loaded]);
        self::assertInstanceOf(VenuePhoto::class, $loadedPhoto);
        self::assertSame($room->id(), $loadedPhoto->room()?->id());
        self::assertSame([2400, 1600, '#8a7f70'], [$loadedPhoto->width(), $loadedPhoto->height(), $loadedPhoto->dominantColor()]);
        self::assertSame(['widths' => [360, 640, 960, 1280, 1920], 'formats' => ['avif', 'webp', 'jpg']], $loadedPhoto->variants()->toArray());

        $loadedPhoto->recordVariants(new GeneratedImage(300, 200, '#000000', new ImageVariants([300], [ImageFormat::Webp, ImageFormat::Jpeg])));
        $this->em->flush();
        $this->em->clear();

        $regenerated = $this->em->find(VenuePhoto::class, $photo->id());
        self::assertInstanceOf(VenuePhoto::class, $regenerated);
        self::assertSame([300, 200, '#000000'], [$regenerated->width(), $regenerated->height(), $regenerated->dominantColor()]);
        self::assertSame(['widths' => [300], 'formats' => ['webp', 'jpg']], $regenerated->variants()->toArray());
    }

    public function test_a_venue_without_a_location_round_trips(): void
    {
        $canton = $this->em->find(Canton::class, 'be');
        self::assertInstanceOf(Canton::class, $canton);
        $cantonOnly = new Venue('Testhaus Kanton', VenueStatus::Published, 80, null, null, null, null, null, null, null, $canton);
        $nothing = new Venue('Testhaus Nichts', VenueStatus::Published, 80, null, null, null, null, null, null);
        $translation = new VenueTranslation($nothing, 'de', 'testhaus-nichts', 'Kurz.');
        $translation->changeRegion('Schweizweit');
        foreach ([$cantonOnly, $nothing, $translation] as $entity) {
            $this->em->persist($entity);
        }
        $this->em->flush();
        $this->em->clear();

        $loadedCantonOnly = $this->em->find(Venue::class, $cantonOnly->id());
        self::assertInstanceOf(Venue::class, $loadedCantonOnly);
        self::assertSame('be', $loadedCantonOnly->canton()?->code());
        self::assertNull($loadedCantonOnly->town());
        self::assertNull($loadedCantonOnly->zip());
        self::assertNull($loadedCantonOnly->lat());
        self::assertNull($loadedCantonOnly->lng());

        $loadedNothing = $this->em->find(Venue::class, $nothing->id());
        self::assertInstanceOf(Venue::class, $loadedNothing);
        self::assertNull($loadedNothing->canton());
        $loadedTranslation = $this->em->getRepository(VenueTranslation::class)->findOneBy(['venue' => $loadedNothing]);
        self::assertInstanceOf(VenueTranslation::class, $loadedTranslation);
        self::assertSame('Schweizweit', $loadedTranslation->region());
    }

    public function test_the_google_place_round_trips(): void
    {
        $placed = $this->venue('Testhaus Google');
        $placed->changeGooglePlace('ChIJN1t_tDeuEmsRUsoyG83frY4', true);
        $plain = $this->venue('Testhaus Ohne');
        $this->em->flush();
        $this->em->clear();

        $loaded = $this->em->find(Venue::class, $placed->id());
        self::assertInstanceOf(Venue::class, $loaded);
        self::assertSame('ChIJN1t_tDeuEmsRUsoyG83frY4', $loaded->googlePlaceId());
        self::assertTrue($loaded->googleRatingHidden());

        $loadedPlain = $this->em->find(Venue::class, $plain->id());
        self::assertInstanceOf(Venue::class, $loadedPlain);
        self::assertNull($loadedPlain->googlePlaceId());
        self::assertFalse($loadedPlain->googleRatingHidden());
    }

    public function test_the_package_and_the_award_round_trip(): void
    {
        $town = $this->em->getRepository(Town::class)->findOneBy(['name' => 'Stäfa']);
        self::assertInstanceOf(Town::class, $town);
        $premium = VenueFactory::new()->package(Package::Premium)->award(Award::BeliebteLocation)->create(['town' => $town]);
        $awarded = VenueFactory::new()->award(Award::Empfehlung)->create(['town' => $town]);
        $plain = $this->venue('Testhaus Gratis');
        $this->em->flush();

        self::assertSame(1, $premium->packageRank());
        self::assertSame(3, $awarded->packageRank());
        self::assertSame(3, $plain->packageRank());
        $this->em->clear();

        $loaded = $this->em->find(Venue::class, $premium->id());
        self::assertInstanceOf(Venue::class, $loaded);
        self::assertSame(Package::Premium, $loaded->package());
        self::assertSame(Award::BeliebteLocation, $loaded->award());
        self::assertSame(1, $loaded->packageRank());

        $loadedAwarded = $this->em->find(Venue::class, $awarded->id());
        self::assertInstanceOf(Venue::class, $loadedAwarded);
        self::assertSame(Package::Free, $loadedAwarded->package());
        self::assertSame(Award::Empfehlung, $loadedAwarded->award());

        $loadedPlain = $this->em->find(Venue::class, $plain->id());
        self::assertInstanceOf(Venue::class, $loadedPlain);
        self::assertSame(Package::Free, $loadedPlain->package());
        self::assertNull($loadedPlain->award());
        self::assertSame(3, $loadedPlain->packageRank());

        $loaded->changePackage(Package::Standard, null);
        $this->em->flush();
        $this->em->clear();

        $changed = $this->em->find(Venue::class, $premium->id());
        self::assertInstanceOf(Venue::class, $changed);
        self::assertSame(Package::Standard, $changed->package());
        self::assertNull($changed->award());
        self::assertSame(2, $changed->packageRank());
    }

    private function venue(string $name): Venue
    {
        $town = $this->em->getRepository(Town::class)->findOneBy(['name' => 'Stäfa']);
        self::assertInstanceOf(Town::class, $town);
        $venue = new Venue($name, VenueStatus::Published, 120, 20, $town, $town->zip(), 'Seestrasse 1', $town->lat(), $town->lng());
        $this->em->persist($venue);

        return $venue;
    }
}
