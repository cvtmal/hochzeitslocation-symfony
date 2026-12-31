<?php

declare(strict_types=1);

namespace App\Tests\Integration\Cms;

use App\Cms\ReadModel\VenueEdit;
use App\Cms\ReadModel\VenueEditFaqEntry;
use App\Cms\ReadModel\VenueEditPartner;
use App\Cms\ReadModel\VenueEditQuery;
use App\Cms\ReadModel\VenueEditRegion;
use App\Cms\ReadModel\VenueEditWeddingPackage;
use App\Cms\ReadModel\VenueHeaderQuery;
use App\Factory\AdminUserFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTermFactory;
use App\Geo\ValueObject\Canton;
use App\Shared\Uid\EntityId;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Integration\Search\ListingQueryTest;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Command\PublishVenue;
use App\Venues\Entity\Venue;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\ValueObject\Award;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartnerCategory;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\PriceLevel;
use App\Venues\ValueObject\PriceUnit;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueStatus;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

final class VenueEditQueryTest extends KernelTestCase
{
    use Factories;
    use ImportsTownDataset;

    private EntityManagerInterface $em;
    private Connection $connection;
    private VenueEditQuery $query;

    protected function setUp(): void
    {
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $this->query = new VenueEditQuery($this->connection, new VenueHeaderQuery($this->connection, ListingQueryTest::enabledLocale()));
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_full_venue_maps_every_card(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->connection->executeStatement(
            "UPDATE venues SET lat = 47.366512, lng = 8.548023, contact_salutation = 'ms', team_note = E'Bitte anrufen.\\nDanke.' WHERE id = ?",
            [$venue->id()],
        );
        $this->connection->executeStatement("UPDATE venue_translations SET custom_kind = 'Zirkuszelt', languages_other = 'Portugiesisch' WHERE venue_id = ? AND locale = 'de'", [$venue->id()]);

        $edit = $this->find($venue);

        self::assertSame($venue->number(), $edit->number());
        self::assertSame((string) $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM venues WHERE id = ?', [$venue->id()]), $edit->loadedAt);
        self::assertSame([50, null, null, 300], [$edit->capacityMin, $edit->capacityIdealMin, $edit->capacityIdealMax, $edit->capacityMax]);
        self::assertSame('8001 Zürich', $edit->town);
        self::assertSame('zh', $edit->cantonCode);
        self::assertSame(['47.366512', '8.548023'], [$edit->lat, $edit->lng]);
        self::assertFalse($edit->coordinatesFromTown);
        self::assertNull($edit->townCentreHint());
        self::assertSame(['0.9', 'Zürich Stadelhofen', '3.2', null, '12.0', 'Zürich'], [$edit->stationKm, $edit->stationName, $edit->highwayKm, $edit->highwayName, $edit->airportKm, $edit->airportName]);
        self::assertSame([DetailVenues::FULL_PHONE, 'info@seeblick.example', 'https://seeblick.example', 'Anna Muster', 'https://www.instagram.com/schloss.seeblick'], [$edit->phone, $edit->inquiryEmail, $edit->website, $edit->contactPerson, $edit->instagram]);
        self::assertSame([ContactSalutation::Ms, "Bitte anrufen.\nDanke."], [$edit->contactSalutation, $edit->teamNote]);
        self::assertSame([Catering::InHouseOrOwn, null, null, null, null], [$edit->catering, $edit->corkageRappen, $edit->overnightRooms, $edit->parkingSpaces, $edit->parkingFree]);
        self::assertSame([PriceLevel::Medium, 1500, PartyAllowed::Limited, true, '02:00'], [$edit->priceLevel, $edit->capacityStanding, $edit->party, $edit->hasCurfew, $edit->curfewAt]);
        self::assertSame(3, $edit->galleryPhotoCount);
        self::assertSame([null, false], [$edit->googlePlaceId, $edit->googleRatingHidden]);

        $de = $edit->translation('de');
        self::assertNotNull($de);
        self::assertSame(DetailVenues::FULL_SLUG, $de->slug);
        self::assertSame('Ein Schloss am See.', $de->summary);
        self::assertSame("Erster Absatz über das Schloss.\n\nZweiter Absatz mit dem Park.", $de->description);
        self::assertSame(['Schloss Seeblick: Hochzeit am See.', '100 Parkplätze (kostenlos)', null], [$de->metaDescription, $de->parkingText, $de->region]);
        self::assertSame(['Romantisch am Wasser', 'Musik im Saal bis 2 Uhr.'], [$de->ambience, $de->partyNote]);
        self::assertSame(['Zirkuszelt', 'Portugiesisch'], [$de->customKind, $de->languagesOther]);
        self::assertNull($edit->translation('fr'));

        self::assertSame(array_map(static fn (TermGroup $group): string => $group->value, TermGroup::cases()), array_keys($edit->terms));
        self::assertSame(['villa'], $edit->terms['kind']);
        self::assertSame(['romantic'], $edit->terms['style']);
        self::assertSame(['lake'], $edit->terms['setting']);
        self::assertSame(['de', 'en'], $edit->terms['language']);
        self::assertSame([], $edit->terms['technology']);
        self::assertSame(['setting' => 'lake'], $edit->mainTerms);
        self::assertSame([], $edit->missingForPublish('de'));

        $header = $edit->header;
        self::assertSame(['Schloss Seeblick', VenueStatus::Published, true], [$header->name, $header->status, $header->isPublished]);
        self::assertSame([Package::Premium, Award::BeliebteLocation], [$header->package, $header->award]);
        self::assertSame(['Zürich', Canton::ZH, null], [$header->place->townName, $header->place->canton, $header->place->region]);
        self::assertSame(['Seestrasse 1', '8001', DetailVenues::FULL_SLUG, null, null], [$header->street, $header->zip, $header->slug, $header->contentKey, $header->cmsEditedAt]);
        self::assertNotNull($header->cover);
        $firstGalleryPhoto = $this->connection->fetchOne('SELECT id FROM venue_photos WHERE venue_id = ? AND room_id IS NULL ORDER BY position LIMIT 1', [$venue->id()]);
        self::assertSame($firstGalleryPhoto, $header->cover->photoId);
        self::assertSame('', $header->cover->alt);
        self::assertNull($header->lastEditor);
    }

    public function test_the_google_place_and_its_switch_are_read(): void
    {
        $venue = DetailVenues::minimal();
        $this->connection->executeStatement("UPDATE venues SET google_place_id = 'ChIJN1t_tDeuEmsRUsoyG83frY4', google_rating_hidden = true WHERE id = ?", [$venue->id()]);

        $edit = $this->find($venue);

        self::assertSame(['ChIJN1t_tDeuEmsRUsoyG83frY4', true], [$edit->googlePlaceId, $edit->googleRatingHidden]);
    }

    public function test_the_regions_come_with_source_and_primary(): void
    {
        $venue = DetailVenues::inCantonOnly(cantonCode: 'sz');
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, 'rule', slug = 'schwyz' FROM regions WHERE slug IN ('schwyz', 'vierwaldstaettersee')",
            ['venue' => $venue->id()],
        );

        $regions = $this->find($venue)->regions;

        self::assertSame(['Schwyz', 'Vierwaldstättersee'], array_map(static fn (VenueEditRegion $region): string => $region->name, $regions));
        self::assertSame(['schwyz', 'vierwaldstaettersee'], array_map(static fn (VenueEditRegion $region): string => $region->slug, $regions));
        self::assertSame(['area', 'hub'], array_map(static fn (VenueEditRegion $region): string => $region->type, $regions));
        self::assertSame(['rule', 'rule'], array_map(static fn (VenueEditRegion $region): string => $region->source, $regions));
        self::assertSame([true, false], array_map(static fn (VenueEditRegion $region): bool => $region->isPrimary, $regions));
        self::assertSame([false, false], array_map(static fn (VenueEditRegion $region): bool => $region->primaryLocked, $regions));
        self::assertSame($this->connection->fetchOne("SELECT id FROM regions WHERE slug = 'schwyz'"), $regions[0]->id);

        self::assertSame([], $this->find(DetailVenues::minimal())->regions);
    }

    public function test_prices_packages_partners_answers_and_video_are_read(): void
    {
        $venue = DetailVenues::minimal();
        $this->em->flush();
        $this->connection->executeStatement(
            "UPDATE venues SET room_rent_from_rappen = 150000, room_rent_to_rappen = 400000, menu_from_rappen = 14500,
                    minimum_spend_rappen = 500000000, video_url = 'https://vimeo.com/76979871' WHERE id = ?",
            [$venue->id()],
        );
        $this->connection->executeStatement(
            "UPDATE venue_translations SET answer_unique = 'Der Blick', answer_photo_spot = 'Am Steg', answer_tip = NULL WHERE venue_id = ? AND locale = 'de'",
            [$venue->id()],
        );
        // Inserted out of order: the read model sorts by position.
        $this->package($venue, 2, 'Abendpaket', 1250000, 'flat', null, null);
        $this->package($venue, 1, 'Ganztag', 18500, 'per_guest', "Apéro\nMenü", 40);
        $this->partner($venue, 2, 'dj', 'DJ Beat', null);
        $this->partner($venue, 1, 'photography', 'Foto Muster', 'https://foto.example');

        $edit = $this->find($venue);

        self::assertSame([150000, 400000, 14500, 500000000], [$edit->roomRentFromRappen, $edit->roomRentToRappen, $edit->menuFromRappen, $edit->minimumSpendRappen]);
        self::assertSame('https://vimeo.com/76979871', $edit->videoUrl);
        self::assertEquals([
            new VenueEditWeddingPackage(1, 'Ganztag', 18500, PriceUnit::PerGuest, "Apéro\nMenü", 40),
            new VenueEditWeddingPackage(2, 'Abendpaket', 1250000, PriceUnit::Flat, null, null),
        ], $edit->weddingPackages);
        self::assertSame(18500, $edit->weddingPackages[0]->priceRappen);
        self::assertEquals([
            new VenueEditPartner(1, PartnerCategory::Photography, 'Foto Muster', 'https://foto.example'),
            new VenueEditPartner(2, PartnerCategory::Dj, 'DJ Beat', null),
        ], $edit->partners);

        $de = $edit->translation('de');
        self::assertNotNull($de);
        self::assertSame(['Der Blick', 'Am Steg', null], [$de->answerUnique, $de->answerPhotoSpot, $de->answerTip]);
    }

    public function test_the_faq_entries_are_read_in_position_order(): void
    {
        $venue = DetailVenues::withFaqEntries($this->em, DetailVenues::minimal());

        $edit = $this->query->find($venue->number());

        self::assertNotNull($edit);
        self::assertEquals([
            new VenueEditFaqEntry(1, 'Gibt es Parkplätze?', "Ja, 40 vor dem Haus.\nSie sind gratis."),
            new VenueEditFaqEntry(2, 'Dürfen Hunde mit?', 'Ja, an der Leine.'),
        ], $edit->faqEntries);
    }

    public function test_a_venue_without_prices_has_nulls_and_empty_lists(): void
    {
        $edit = $this->find(DetailVenues::minimal());

        self::assertSame([null, null, null, null, null], [$edit->roomRentFromRappen, $edit->roomRentToRappen, $edit->menuFromRappen, $edit->minimumSpendRappen, $edit->videoUrl]);
        self::assertSame([], $edit->weddingPackages);
        self::assertSame([], $edit->partners);
        self::assertSame([], $edit->faqEntries);
        $de = $edit->translation('de');
        self::assertNotNull($de);
        self::assertSame([null, null, null], [$de->answerUnique, $de->answerPhotoSpot, $de->answerTip]);
    }

    /** #79: the Hochzeit, Preise, Rechnung and Angebot cards' new columns, days as `Y-m-d`, km as Postgres prints it. */
    public function test_the_ausstattung_fields_are_read(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->connection->executeStatement(
            "UPDATE venues SET has_curfew = TRUE, curfew_extendable = TRUE, hotel_nearby_km = 3.5, external_caterer_fee_rappen = 40000,
                legal_name = 'Seeblick Gastro AG', billing_address = E'Postfach\\n8001 Zürich', offer_from = '2026-11-01', offer_until = '2027-03-31'
             WHERE id = ?",
            [$venue->id()],
        );
        $this->connection->executeStatement("UPDATE venue_translations SET offer_text = 'Nov.–März −20 %' WHERE venue_id = ? AND locale = 'de'", [$venue->id()]);

        $edit = $this->find($venue);

        self::assertSame([true, '3.5', 40000], [$edit->curfewExtendable, $edit->hotelNearbyKm, $edit->externalCatererFeeRappen]);
        self::assertSame(['Seeblick Gastro AG', "Postfach\n8001 Zürich"], [$edit->legalName, $edit->billingAddress]);
        self::assertSame(['2026-11-01', '2027-03-31'], [$edit->offerFrom, $edit->offerUntil]);
        self::assertSame('Nov.–März −20 %', $edit->translation('de')?->offerText);
    }

    public function test_a_venue_without_the_ausstattung_fields_has_nulls(): void
    {
        $edit = $this->find(DetailVenues::minimal());

        self::assertSame([null, null, null], [$edit->curfewExtendable, $edit->hotelNearbyKm, $edit->externalCatererFeeRappen]);
        self::assertSame([null, null, null, null], [$edit->legalName, $edit->billingAddress, $edit->offerFrom, $edit->offerUntil]);
        self::assertNull($edit->translation('de')?->offerText);
    }

    /** #83: the numbers of the Hochzeit card and «Parkplätze gratis», true and false. */
    public function test_the_form_cleanup_numbers_are_read(): void
    {
        $free = $this->find(DetailVenues::withFormCleanup($this->em, DetailVenues::full($this->em)));
        self::assertSame([Catering::InHouseOrOwn, 1_500, 12, 40, true], [$free->catering, $free->corkageRappen, $free->overnightRooms, $free->parkingSpaces, $free->parkingFree]);
        self::assertSame(['corkage', 'dance_floor', 'overnight', 'parking'], $this->sorted($free->terms['amenity']));

        $paid = $this->find(DetailVenues::withFormCleanup($this->em, DetailVenues::minimal(), parkingFree: false));
        self::assertFalse($paid->parkingFree);
    }

    /**
     * @param list<string> $codes
     *
     * @return list<string>
     */
    private function sorted(array $codes): array
    {
        sort($codes);

        return $codes;
    }

    public function test_a_minimal_venue_has_nulls_and_the_publish_gaps(): void
    {
        $venue = DetailVenues::minimal();

        $edit = $this->find($venue);

        self::assertSame('3004 Bern', $edit->town);
        self::assertSame('be', $edit->cantonCode);
        self::assertSame([null, null, null], [$edit->capacityMin, $edit->stationKm, $edit->stationName]);
        self::assertSame([null, null, null, null, null, null], [$edit->phone, $edit->catering, $edit->corkageRappen, $edit->overnightRooms, $edit->parkingSpaces, $edit->parkingFree]);
        self::assertSame([null, null, null], [$edit->priceLevel, $edit->hasCurfew, $edit->curfewAt]);
        self::assertSame([null, null, null, null], [$edit->contactSalutation, $edit->teamNote, $edit->translation('de')?->customKind, $edit->translation('de')?->languagesOther]);
        self::assertSame([], $edit->mainTerms);
        self::assertSame([null, false], [$edit->googlePlaceId, $edit->googleRatingHidden]);
        self::assertSame(0, $edit->galleryPhotoCount);
        self::assertNull($edit->header->cover);
        self::assertSame([VenueEdit::MISSING_MAIN_KIND, VenueEdit::MISSING_PHOTO], $edit->missingForPublish('de'));
    }

    public function test_a_venue_without_place(): void
    {
        $edit = $this->find(DetailVenues::withoutPlace());

        self::assertSame([null, null], [$edit->town, $edit->cantonCode]);
        self::assertFalse($edit->header->place->isKnown());
        self::assertSame([null, null], [$edit->header->street, $edit->header->zip]);
    }

    public function test_a_venue_in_a_canton_only(): void
    {
        $edit = $this->find(DetailVenues::inCantonOnly(cantonCode: 'ti'));

        self::assertNull($edit->town);
        self::assertSame('ti', $edit->cantonCode);
        self::assertSame(Canton::TI, $edit->header->place->canton);
        self::assertNull($edit->header->place->townName);
    }

    public function test_a_venue_with_a_region_only(): void
    {
        $edit = $this->find(DetailVenues::inRegionOnly($this->em, 'Rheintal'));

        self::assertSame([null, null], [$edit->town, $edit->cantonCode]);
        self::assertSame('Rheintal', $edit->translation('de')?->region);
        self::assertSame('Rheintal', $edit->header->place->region);
    }

    public function test_town_centre_coordinates_name_the_town(): void
    {
        $venue = DetailVenues::minimal();
        $this->connection->executeStatement('UPDATE venues SET lat = 46.948, lng = 7.4474, coordinates_from_town = TRUE WHERE id = ?', [$venue->id()]);

        $edit = $this->find($venue);

        self::assertTrue($edit->coordinatesFromTown);
        self::assertSame('Bern', $edit->townCentreHint());
    }

    public function test_an_unknown_or_out_of_range_number_is_null(): void
    {
        self::assertNull($this->query->find(999_999_999));
        self::assertNull($this->query->find(0));
        self::assertNull($this->query->find(\PHP_INT_MAX));
    }

    public function test_an_unpublished_venue_is_found(): void
    {
        $venue = DetailVenues::minimal();
        $this->connection->executeStatement("UPDATE venues SET status = 'unpublished' WHERE id = ?", [$venue->id()]);

        $header = $this->find($venue)->header;

        self::assertSame(VenueStatus::Unpublished, $header->status);
        self::assertFalse($header->isPublished);
    }

    public function test_a_room_photo_is_no_gallery_photo(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->connection->executeStatement('DELETE FROM venue_photos WHERE venue_id = ? AND room_id IS NULL', [$venue->id()]);

        $edit = $this->find($venue);

        self::assertSame(0, $edit->galleryPhotoCount);
        self::assertNull($edit->header->cover);
        self::assertSame([VenueEdit::MISSING_PHOTO], $edit->missingForPublish('de'));
    }

    public function test_a_blank_summary_counts_as_missing(): void
    {
        $venue = DetailVenues::minimal();
        $this->connection->executeStatement("UPDATE venue_translations SET summary = '   ' WHERE venue_id = ?", [$venue->id()]);

        self::assertContains(VenueEdit::MISSING_SUMMARY, $this->find($venue)->missingForPublish('de'));
    }

    public function test_the_checklist_agrees_with_publish_venue(): void
    {
        $cases = [
            'nothing missing' => DetailVenues::full($this->em),
            'two gaps' => DetailVenues::minimal(),
            'no summary' => DetailVenues::full($this->em, 'ohne-text', 'Ohne Text'),
            'room photo only' => DetailVenues::full($this->em, 'nur-raumfoto', 'Nur Raumfoto'),
            'only a photo' => DetailVenues::withoutPlace(),
        ];
        $this->connection->executeStatement("UPDATE venue_translations SET summary = '' WHERE venue_id = ?", [$cases['no summary']->id()]);
        $this->connection->executeStatement('DELETE FROM venue_photos WHERE venue_id = ? AND room_id IS NULL', [$cases['room photo only']->id()]);
        VenuePhotoFactory::createOne(['venue' => $cases['only a photo'], 'position' => 1]);
        // A Weitere Art is no Haupt-Art: the gap stays.
        VenueTermFactory::new()->term(TermGroup::Kind, 'farm_barn')->create(['venue' => $cases['two gaps']]);
        $this->connection->executeStatement("UPDATE venues SET status = 'unpublished'");

        foreach ($cases as $label => $venue) {
            self::assertSame($this->publishGaps($venue), $this->find($venue)->missingForPublish('de'), $label);
        }
    }

    public function test_the_last_editor_is_the_newest_audit_row(): void
    {
        $venue = DetailVenues::minimal();
        $staff = AdminUserFactory::createOne(['displayName' => 'Andrea Keller']);
        $this->audit($venue, 'admin_user', $staff->id(), '2026-10-01 10:00:00+02');
        $this->audit($venue, 'console', null, '2026-10-02 10:00:00+02');
        $this->audit($venue, 'admin_user', $staff->id(), '2026-10-03 10:00:00+02');

        $editor = $this->find($venue)->header->lastEditor;

        self::assertNotNull($editor);
        self::assertSame('Andrea Keller', $editor->name);
        self::assertEquals(new \DateTimeImmutable('2026-10-03 10:00:00+02'), $editor->at);
    }

    public function test_a_console_row_has_no_editor_name(): void
    {
        $venue = DetailVenues::minimal();
        $this->audit($venue, 'console', null, '2026-10-02 10:00:00+02');

        $editor = $this->find($venue)->header->lastEditor;

        self::assertNotNull($editor);
        self::assertNull($editor->name);
    }

    private function find(Venue $venue): VenueEdit
    {
        $this->em->flush();
        $edit = $this->query->find($venue->number());
        self::assertNotNull($edit);

        return $edit;
    }

    /**
     * @return list<string>
     */
    private function publishGaps(Venue $venue): array
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        $this->connection->executeStatement('SAVEPOINT publish_gaps');
        try {
            $bus->dispatch(new PublishVenue($venue->number()));

            return [];
        } catch (HandlerFailedException $failure) {
            return VenueRuleViolation::unwrap($failure)->missing;
        } finally {
            $this->connection->executeStatement('ROLLBACK TO SAVEPOINT publish_gaps');
            $this->em->clear();
        }
    }

    private function package(Venue $venue, int $position, string $title, int $priceRappen, string $unit, ?string $content, ?int $minGuests): void
    {
        $this->connection->insert('venue_wedding_packages', [
            'id' => EntityId::generate(),
            'venue_id' => $venue->id(),
            'position' => $position,
            'title' => $title,
            'price_rappen' => $priceRappen,
            'price_unit' => $unit,
            'content' => $content,
            'min_guests' => $minGuests,
        ]);
    }

    private function partner(Venue $venue, int $position, string $category, string $name, ?string $website): void
    {
        $this->connection->insert('venue_partners', [
            'id' => EntityId::generate(),
            'venue_id' => $venue->id(),
            'position' => $position,
            'category' => $category,
            'name' => $name,
            'website' => $website,
        ]);
    }

    private function audit(Venue $venue, string $actorType, ?string $actorId, string $at): void
    {
        $this->connection->insert('admin_audit_log', [
            'id' => EntityId::generate(),
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'command' => 'App\Venues\Command\ChangeVenueBasics',
            'subject_type' => 'venue',
            'subject_id' => (string) $venue->number(),
            'changes' => '{}',
            'created_at' => $at,
        ]);
    }
}
