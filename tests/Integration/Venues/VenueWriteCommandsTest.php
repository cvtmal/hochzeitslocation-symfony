<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\RoomFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Factory\VenueTermFactory;
use App\Factory\VenueTranslationFactory;
use App\Shared\Translation\EnabledLocale;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\Command\ChangeVenueBasics;
use App\Venues\Command\ChangeVenueCapacity;
use App\Venues\Command\ChangeVenueContact;
use App\Venues\Command\ChangeVenueTeamNote;
use App\Venues\Command\ChangeVenueTerms;
use App\Venues\Command\ChangeVenueTexts;
use App\Venues\Command\ChangeVenueWeddingFacts;
use App\Venues\Command\CreateVenue;
use App\Venues\Command\PublishVenue;
use App\Venues\Command\RecordVenueCreated;
use App\Venues\Command\UnpublishVenue;
use App\Venues\CommandHandler\ChangeVenueBasicsHandler;
use App\Venues\Entity\Venue;
use App\Venues\Entity\VenueTranslation;
use App\Venues\Exception\StaleEdit;
use App\Venues\Exception\VenueRuleViolation;
use App\Venues\Repository\VenueRepository;
use App\Venues\SlugAllocator;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\ContactSalutation;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\PartyAllowed;
use App\Venues\ValueObject\TermGroup;
use App\Venues\ValueObject\VenueKind;
use App\Venues\ValueObject\VenueStatus;
use App\Venues\VenueEditing;
use App\Venues\VenueSlugs;
use Doctrine\Persistence\ManagerRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Zenstruck\Foundry\Test\Factories;

/**
 * The CMS venue commands of #24 (Steps 4.1, 4.2, 4.4–4.10) through command.bus against
 * app_test in a rolled-back transaction: the entity change, updated_at, cms_edited_at, the
 * purge and the audit row. RelocateVenue and DeleteVenue have their own tests.
 */
final class VenueWriteCommandsTest extends KernelTestCase
{
    use DispatchesVenueCommands;
    use Factories;
    use ImportsTownDataset;
    use RollsBackDatabase;

    public function test_a_rename_moves_the_slug_with_history(): void
    {
        $venue = $this->venueWithSlug('alter-name');
        $this->ageVenue($venue);
        $token = $this->token($venue);

        $this->dispatch(new ChangeVenueBasics($venue->number(), $token, ['name', 'capacityMin', 'capacityMax'], 'Schloss Neuname', null, 20, null, null, 200));

        $saved = $this->reload($venue);
        self::assertSame('Schloss Neuname', $saved->name());
        self::assertSame(20, $saved->capacityMin());
        self::assertSame(200, $saved->capacityMax());
        self::assertSame('schloss-neuname', $this->slug($venue));
        self::assertSame(['alter-name'], $this->history($venue));
        self::assertNotNull($saved->cmsEditedAt());
        self::assertNotSame($token, $this->token($venue));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);
        self::assertEquals(
            [['command' => ChangeVenueBasics::class, 'changes' => ['changed' => ['name', 'capacityMin', 'capacityMax']]]],
            $this->auditRows($venue->number()),
        );
    }

    public function test_a_slug_typed_by_hand(): void
    {
        $venue = $this->venueWithSlug('alter-name');

        $this->dispatch(new ChangeVenueBasics($venue->number(), $this->token($venue), ['slug'], $venue->name(), 'eigener-slug', $venue->capacityMin(), null, null, $venue->capacityMax()));

        self::assertSame('eigener-slug', $this->slug($venue));
        self::assertSame(['alter-name'], $this->history($venue));
        self::assertEquals(['changed' => ['slug'], 'slug' => 'eigener-slug'], $this->auditRows($venue->number())[0]['changes']);
    }

    public function test_a_rename_and_a_typed_slug_at_once_keep_the_typed_slug(): void
    {
        $venue = $this->venueWithSlug('alter-name');

        $this->dispatch(new ChangeVenueBasics($venue->number(), $this->token($venue), ['name', 'slug'], 'Ganz Anders', 'mein-slug', null, null, null, 100));

        self::assertSame('Ganz Anders', $this->reload($venue)->name());
        self::assertSame('mein-slug', $this->slug($venue));
        self::assertSame(['alter-name'], $this->history($venue));
    }

    public function test_a_slug_of_another_venue_is_refused(): void
    {
        $this->venueWithSlug('besetzt');
        $venue = $this->venueWithSlug('alter-name');

        $violation = $this->violation(new ChangeVenueBasics($venue->number(), $this->token($venue), ['slug'], $venue->name(), 'besetzt', null, null, null, 100));

        self::assertSame('venue.error.slug_taken', $violation->translationKey());
        self::assertSame('slug', $violation->field);
        self::assertSame('alter-name', $this->slug($venue));
        self::assertNull($this->reload($venue)->cmsEditedAt());
        self::assertSame([], $this->auditRows($venue->number()));
    }

    public function test_a_name_without_letters_is_refused(): void
    {
        $venue = $this->venueWithSlug('alter-name');

        $violation = $this->violation(new ChangeVenueBasics($venue->number(), $this->token($venue), ['name'], '–––', null, null, null, null, 100));

        self::assertSame('venue.error.slug_without_letters', $violation->translationKey());
    }

    public function test_the_unique_index_decides_a_race_for_a_slug(): void
    {
        $this->venueWithSlug('besetzt');
        $venue = $this->venueWithSlug('alter-name');
        $token = $this->token($venue);
        $registry = self::getContainer()->get(ManagerRegistry::class);
        self::assertInstanceOf(ManagerRegistry::class, $registry);
        $blind = new class($registry) extends VenueRepository {
            public function isSlugTaken(string $locale, string $slug, ?string $exceptVenueId): bool
            {
                return false; // the other save has not committed yet
            }
        };
        $editing = self::getContainer()->get(VenueEditing::class);
        $venues = self::getContainer()->get(VenueRepository::class);
        $locales = self::getContainer()->get(EnabledLocale::class);
        self::assertInstanceOf(VenueEditing::class, $editing);
        self::assertInstanceOf(VenueRepository::class, $venues);
        self::assertInstanceOf(EnabledLocale::class, $locales);
        $handler = new ChangeVenueBasicsHandler($editing, $venues, new VenueSlugs(new SlugAllocator($blind), $this->em), $locales, $this->em);

        try {
            $handler(new ChangeVenueBasics($venue->number(), $token, ['slug'], $venue->name(), 'besetzt', null, null, null, 100));
            self::fail('The unique index should have refused the slug.');
        } catch (VenueRuleViolation $violation) {
            self::assertSame('venue.error.slug_taken', $violation->translationKey());
        }
    }

    public function test_a_stale_token_changes_nothing(): void
    {
        $venue = $this->venueWithSlug('alter-name');
        $stale = (string) ((int) $this->token($venue) - 60);

        try {
            $this->dispatch(new ChangeVenueBasics($venue->number(), $stale, ['name'], 'Neu', null, null, null, null, 100));
            self::fail('A stale token should fail.');
        } catch (HandlerFailedException $failure) {
            self::assertCount(1, $failure->getWrappedExceptions(StaleEdit::class));
        }

        self::assertNotSame('Neu', $this->reload($venue)->name());
        self::assertSame([], $this->purger()->venues);
        self::assertSame([], $this->auditRows($venue->number()));
    }

    public function test_texts_change_and_the_slug_stays(): void
    {
        $venue = $this->venueWithSlug('alter-name');
        $this->ageVenue($venue);
        $token = $this->token($venue);

        $this->dispatch(new ChangeVenueTexts($venue->number(), $token, ['summary', 'description'], [
            'de' => ['summary' => 'Neue Kurzbeschreibung.', 'description' => "Erster Absatz.\n\nZweiter Absatz.", 'metaDescription' => 'Meta.', 'parkingText' => 'Parkplätze vor dem Haus.'],
        ]));

        $row = $this->connection->fetchAssociative('SELECT slug, summary, description, meta_description, parking_text FROM venue_translations WHERE venue_id = ?', [$venue->id()]);
        self::assertSame(['slug' => 'alter-name', 'summary' => 'Neue Kurzbeschreibung.', 'description' => "Erster Absatz.\n\nZweiter Absatz.", 'meta_description' => 'Meta.', 'parking_text' => 'Parkplätze vor dem Haus.'], $row);
        self::assertNotSame($token, $this->token($venue));
        self::assertNotNull($this->reload($venue)->cmsEditedAt());
        self::assertSame(['changed' => ['summary', 'description']], $this->auditRows($venue->number())[0]['changes']);
    }

    public function test_terms_store_the_haupt_art_kinds_styles_setting_and_apero_location_and_leave_the_wedding_groups(): void
    {
        $venue = $this->venueWithSlug('merkmale');
        VenueTermFactory::new()->term(TermGroup::Ceremony, 'chapel')->create(['venue' => $venue]);

        $this->dispatch(new ChangeVenueTerms($venue->number(), $this->token($venue), ['mainKind', 'terms'], [
            'kind' => ['hotel', 'restaurant', 'villa'],
            'style' => ['elegant', 'historic'],
            'setting' => ['forest', 'lake'],
        ], ['setting' => 'lake'], VenueKind::Castle, true));

        self::assertSame(
            ['ceremony:chapel', 'kind:hotel', 'kind:restaurant', 'kind:villa', 'setting:forest', 'setting:lake*', 'style:elegant', 'style:historic'],
            $this->terms($venue),
        );
        $saved = $this->reload($venue);
        self::assertSame(VenueKind::Castle, $saved->mainKind());
        self::assertTrue($saved->aperoLocation());
        self::assertNotNull($saved->cmsEditedAt());
        self::assertSame(['changed' => ['mainKind', 'terms']], $this->auditRows($venue->number())[0]['changes']);

        $this->dispatch(new ChangeVenueTerms($venue->number(), $this->token($venue), ['terms'], ['kind' => ['castle'], 'setting' => ['forest']], ['setting' => null], VenueKind::Villa, false));

        self::assertSame(['ceremony:chapel', 'kind:castle', 'setting:forest'], $this->terms($venue));
        $saved = $this->reload($venue);
        self::assertSame(VenueKind::Villa, $saved->mainKind());
        self::assertFalse($saved->aperoLocation());
    }

    public function test_terms_refuse_a_fourth_weitere_art(): void
    {
        $venue = $this->venueWithSlug('vier-arten');
        VenueTermFactory::new()->term(TermGroup::Kind, 'ship')->create(['venue' => $venue]);

        $violation = $this->violation(new ChangeVenueTerms($venue->number(), $this->token($venue), ['terms'], [
            'kind' => ['hotel', 'restaurant', 'villa', 'winery'],
            'setting' => ['lake'],
        ], [], VenueKind::Castle, true));

        self::assertSame('venue.error.too_many_kinds', $violation->translationKey());
        self::assertSame('kind', $violation->field);
        $this->assertTermsUntouched($venue, ['kind:ship']);
    }

    public function test_terms_count_a_repeated_weitere_art_once(): void
    {
        $venue = $this->venueWithSlug('doppelt');

        $this->dispatch(new ChangeVenueTerms($venue->number(), $this->token($venue), ['terms'], ['kind' => ['hotel', 'hotel', 'restaurant', 'villa']], [], VenueKind::Castle, false));

        self::assertSame(['kind:hotel', 'kind:restaurant', 'kind:villa'], $this->terms($venue));
    }

    public function test_terms_refuse_the_haupt_art_among_the_weitere_arten(): void
    {
        $venue = $this->venueWithSlug('haupt-art-doppelt');
        VenueTermFactory::new()->term(TermGroup::Kind, 'ship')->create(['venue' => $venue]);

        $violation = $this->violation(new ChangeVenueTerms($venue->number(), $this->token($venue), ['terms'], ['kind' => ['castle', 'villa']], [], VenueKind::Castle, true));

        self::assertSame('venue.error.main_kind_among_kinds', $violation->translationKey());
        self::assertSame('kind', $violation->field);
        $this->assertTermsUntouched($venue, ['kind:ship']);
    }

    public function test_terms_refuse_a_published_venue_without_haupt_art(): void
    {
        $venue = VenueFactory::new()->mainKind()->create(['status' => VenueStatus::Published]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'online', 'summary' => 'Ein Ort für die Hochzeit.']);
        VenueTermFactory::new()->term(TermGroup::Kind, 'ship')->create(['venue' => $venue]);

        $violation = $this->violation(new ChangeVenueTerms($venue->number(), $this->token($venue), ['mainKind'], ['kind' => ['villa']], [], null, true));

        self::assertSame('venue.error.main_kind_required', $violation->translationKey());
        self::assertSame('mainKind', $violation->field);
        self::assertSame(['kind:ship'], $this->terms($venue));
        self::assertSame('hall', $this->connection->fetchOne('SELECT main_kind FROM venues WHERE id = ?', [$venue->id()]));
        self::assertFalse((bool) $this->connection->fetchOne('SELECT apero_location FROM venues WHERE id = ?', [$venue->id()]));
    }

    public function test_terms_let_a_draft_go_without_haupt_art(): void
    {
        $venue = $this->venueWithSlug('entwurf');

        $this->dispatch(new ChangeVenueTerms($venue->number(), $this->token($venue), ['terms'], ['style' => ['boho']], [], null, false));

        self::assertSame(['style:boho'], $this->terms($venue));
        self::assertNull($this->reload($venue)->mainKind());
    }

    public function test_the_free_kind_is_stored_kept_when_not_stated_and_dropped_with_another_haupt_art(): void
    {
        $venue = $this->venueWithSlug('zirkus');

        $this->dispatch($this->kind($venue, VenueKind::Special, ['de' => 'Zirkuszelt']));
        self::assertSame('Zirkuszelt', $this->customKind($venue));

        $this->dispatch($this->kind($venue, VenueKind::Special));
        self::assertSame('Zirkuszelt', $this->customKind($venue));

        $this->dispatch($this->kind($venue, VenueKind::Special, ['de' => null]));
        self::assertNull($this->customKind($venue));

        $this->dispatch($this->kind($venue, VenueKind::Special, ['de' => 'Zirkuszelt']));
        $this->dispatch($this->kind($venue, VenueKind::Hall));
        self::assertNull($this->customKind($venue));
    }

    #[TestWith([VenueKind::Castle])]
    #[TestWith([null])]
    public function test_a_free_kind_without_the_haupt_art_special_is_refused(?VenueKind $mainKind): void
    {
        $venue = $this->venueWithSlug('kein-zirkus');
        $this->dispatch($this->kind($venue, VenueKind::Special, ['de' => 'Zirkuszelt']));

        $violation = $this->violation($this->kind($venue, $mainKind, ['de' => 'Jurte']));

        self::assertSame('venue.error.custom_kind_needs_special', $violation->translationKey());
        self::assertSame('mainKind', $violation->field);
        self::assertSame(VenueKind::Special, $this->reload($venue)->mainKind());
        self::assertSame('Zirkuszelt', $this->customKind($venue));
    }

    public function test_the_note_to_the_team_is_stored(): void
    {
        $venue = $this->venueWithSlug('hinweis');

        $this->dispatch(new ChangeVenueTeamNote($venue->number(), $this->token($venue), ['teamNote'], "Bitte anrufen.\nDanke."));

        self::assertSame("Bitte anrufen.\nDanke.", $this->reload($venue)->teamNote());
        self::assertSame(['changed' => ['teamNote']], $this->auditRows($venue->number())[0]['changes']);
    }

    public function test_the_further_languages_are_stored_and_kept_when_not_stated(): void
    {
        $venue = $this->venueWithSlug('sprachen');

        $this->dispatch($this->weddingTexts($venue, ['ambience' => null, 'partyNote' => null, 'languagesOther' => 'Portugiesisch']));
        self::assertSame('Portugiesisch', $this->languagesOther($venue));

        $this->dispatch($this->weddingTexts($venue, ['ambience' => null, 'partyNote' => null]));
        self::assertSame('Portugiesisch', $this->languagesOther($venue));

        $this->dispatch($this->weddingTexts($venue, ['ambience' => null, 'partyNote' => null, 'languagesOther' => null]));
        self::assertNull($this->languagesOther($venue));
    }

    public function test_wedding_facts_round_trip_and_leave_the_filter_groups(): void
    {
        $venue = $this->venueWithSlug('hochzeit');
        VenueTermFactory::new()->term(TermGroup::Setting, 'lake')->main()->create(['venue' => $venue]);

        $this->dispatch(new ChangeVenueWeddingFacts(
            $venue->number(),
            $this->token($venue),
            ['party'],
            200,
            PartyAllowed::Limited,
            true,
            '00:30',
            ['de' => ['ambience' => 'Romantisch', 'partyNote' => 'Bis halb eins.']],
            ['ceremony' => ['chapel', 'free_ceremony'], 'amenity' => ['corkage', 'overnight', 'parking'], 'language' => ['de', 'en'], 'usage' => ['exclusive'], 'table_shape' => ['round_tables'], 'rules' => ['candles', 'live_band'], 'service' => ['coordinator', 'furniture_included']],
            true,
            '2.5',
            Catering::InHouseOrOwn,
            1_500,
            12,
            40,
            true,
        ));

        $saved = $this->reload($venue);
        self::assertSame(200, $saved->capacityStanding());
        self::assertSame(PartyAllowed::Limited, $saved->party());
        self::assertTrue($saved->hasCurfew());
        self::assertSame('00:30', $saved->curfewAt()?->format('H:i'));
        self::assertTrue($saved->curfewExtendable());
        self::assertSame(2.5, $saved->hotelNearbyKm());
        self::assertSame(
            [Catering::InHouseOrOwn, 1_500, 12, 40, true],
            [$saved->catering(), $saved->corkageRappen(), $saved->overnightRooms(), $saved->parkingSpaces(), $saved->parkingFree()],
        );
        self::assertSame(
            ['ambience' => 'Romantisch', 'party_note' => 'Bis halb eins.'],
            $this->connection->fetchAssociative('SELECT ambience, party_note FROM venue_translations WHERE venue_id = ?', [$venue->id()]),
        );
        self::assertSame(['amenity:corkage', 'amenity:overnight', 'amenity:parking', 'ceremony:chapel', 'ceremony:free_ceremony', 'language:de', 'language:en', 'rules:candles', 'rules:live_band', 'service:coordinator', 'service:furniture_included', 'setting:lake*', 'table_shape:round_tables', 'usage:exclusive'], $this->terms($venue));

        $this->dispatch(new ChangeVenueWeddingFacts($venue->number(), $this->token($venue), ['party'], null, null, null, null, ['de' => ['ambience' => null, 'partyNote' => null]], [], null, null, null, null, null, null, null));

        $cleared = $this->reload($venue);
        self::assertNull($cleared->party());
        self::assertNull($cleared->hasCurfew());
        self::assertNull($cleared->curfewAt());
        self::assertNull($cleared->curfewExtendable());
        self::assertNull($cleared->hotelNearbyKm());
        self::assertSame([null, null, null, null, null], [$cleared->catering(), $cleared->corkageRappen(), $cleared->overnightRooms(), $cleared->parkingSpaces(), $cleared->parkingFree()]);
        self::assertSame(['setting:lake*'], $this->terms($venue));
    }

    public function test_a_number_sets_its_tick(): void
    {
        $venue = $this->venueWithSlug('zahl-und-haekchen');

        $this->dispatch($this->weddingFacts($venue, ['amenity' => ['dance_floor']], corkageRappen: 0, overnightRooms: 8, parkingSpaces: 25));

        self::assertSame(['amenity:corkage', 'amenity:dance_floor', 'amenity:overnight', 'amenity:parking'], $this->terms($venue));
        $saved = $this->reload($venue);
        self::assertSame([0, 8, 25], [$saved->corkageRappen(), $saved->overnightRooms(), $saved->parkingSpaces()]);
    }

    public function test_free_parking_with_a_number_of_spaces_alone_is_kept(): void
    {
        $venue = $this->venueWithSlug('gratis-mit-zahl');

        $this->dispatch($this->weddingFacts($venue, [], parkingSpaces: 30, parkingFree: true));

        self::assertSame(['amenity:parking'], $this->terms($venue));
        self::assertTrue($this->reload($venue)->parkingFree());
    }

    public function test_free_parking_without_the_parking_tick_is_refused(): void
    {
        $venue = $this->venueWithSlug('gratis-ohne-parkplatz');
        VenueTermFactory::new()->term(TermGroup::Amenity, 'dance_floor')->create(['venue' => $venue]);

        $violation = $this->violation($this->weddingFacts($venue, ['amenity' => ['overnight']], parkingFree: true));

        self::assertSame('venue.error.parking_free_without_parking', $violation->translationKey());
        self::assertSame('parkingFree', $violation->field);
        $this->assertTermsUntouched($venue, ['amenity:dance_floor']);
        self::assertNull($this->reload($venue)->parkingFree());
    }

    public function test_not_free_parking_without_the_parking_tick_is_stored_as_unknown(): void
    {
        $venue = $this->venueWithSlug('nicht-gratis-ohne-parkplatz');

        $this->dispatch($this->weddingFacts($venue, [], parkingFree: false));

        self::assertNull($this->reload($venue)->parkingFree());
        self::assertSame([], $this->terms($venue));
    }

    public function test_more_than_one_usage_is_refused(): void
    {
        $venue = $this->venueWithSlug('zwei-nutzungen');
        VenueTermFactory::new()->term(TermGroup::Usage, 'exclusive')->create(['venue' => $venue]);

        $violation = $this->violation($this->weddingFacts($venue, ['usage' => ['exclusive', 'multiple_weddings']]));

        self::assertSame('venue.error.more_than_one_usage', $violation->translationKey());
        self::assertSame('usage', $violation->field);
        $this->assertTermsUntouched($venue, ['usage:exclusive']);
    }

    public function test_a_repeated_usage_counts_once(): void
    {
        $venue = $this->venueWithSlug('eine-nutzung');

        $this->dispatch($this->weddingFacts($venue, ['usage' => ['wedding_and_regular', 'wedding_and_regular']]));

        self::assertSame(['usage:wedding_and_regular'], $this->terms($venue));
    }

    public function test_a_new_maximum_saves_marks_the_edit_purges_and_audits(): void
    {
        $venue = $this->venueWithSlug('alter-name');
        $this->ageVenue($venue);
        $token = $this->token($venue);

        $this->dispatch(new ChangeVenueCapacity($venue->number(), $token, ['capacityMax'], null, null, null, 250));

        $saved = $this->reload($venue);
        self::assertSame(250, $saved->capacityMax());
        self::assertNotNull($saved->cmsEditedAt());
        self::assertNotSame($token, $this->token($venue));
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);
        self::assertEquals(
            [['command' => ChangeVenueCapacity::class, 'changes' => ['changed' => ['capacityMax']]]],
            $this->auditRows($venue->number()),
        );
    }

    /**
     * @return iterable<string, array{class-string}>
     */
    public static function capacityCommands(): iterable
    {
        yield 'back office' => [ChangeVenueBasics::class];
        yield '/konto' => [ChangeVenueCapacity::class];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('capacityCommands')]
    public function test_minimum_ideal_range_and_maximum_are_stored(string $class): void
    {
        $venue = $this->venueWithSlug('alter-name');

        $this->dispatch($this->capacityCommand($class, $venue, 30, 60, 90, 150));

        self::assertSame([30, 60, 90, 150], $this->capacity($this->reload($venue)));
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('capacityCommands')]
    public function test_numbers_that_do_not_fit_are_refused(string $class): void
    {
        $venue = $this->venueWithSlug('alter-name');
        $before = $this->capacity($venue);

        foreach ([
            [200, null, null, 150, 'capacityMax'],
            [null, 100, 90, 150, 'capacityIdealMax'],
            [null, 10, 200, 150, 'capacityIdealMax'],
        ] as [$min, $idealMin, $idealMax, $max, $field]) {
            self::assertSame($field, $this->violation($this->capacityCommand($class, $venue, $min, $idealMin, $idealMax, $max))->field);
            self::assertSame($before, $this->capacity($this->reload($venue)));
        }
    }

    private function capacityCommand(string $class, Venue $venue, ?int $min, ?int $idealMin, ?int $idealMax, int $max): ChangeVenueBasics|ChangeVenueCapacity
    {
        return ChangeVenueBasics::class === $class
            ? new ChangeVenueBasics($venue->number(), $this->token($venue), ['capacityMax'], $venue->name(), null, $min, $idealMin, $idealMax, $max)
            : new ChangeVenueCapacity($venue->number(), $this->token($venue), ['capacityMax'], $min, $idealMin, $idealMax, $max);
    }

    /**
     * @return list<int|null>
     */
    private function capacity(Venue $venue): array
    {
        return [$venue->capacityMin(), $venue->capacityIdealMin(), $venue->capacityIdealMax(), $venue->capacityMax()];
    }

    public function test_a_stale_token_leaves_the_maximum(): void
    {
        $venue = $this->venueWithSlug('alter-name');
        $stale = (string) ((int) $this->token($venue) - 60);

        try {
            $this->dispatch(new ChangeVenueCapacity($venue->number(), $stale, ['capacityMax'], null, null, null, 250));
            self::fail('A stale token should fail.');
        } catch (HandlerFailedException $failure) {
            self::assertCount(1, $failure->getWrappedExceptions(StaleEdit::class));
        }

        self::assertSame(120, $this->reload($venue)->capacityMax());
        self::assertSame([], $this->auditRows($venue->number()));
    }

    public function test_contact_values_never_reach_the_audit_log(): void
    {
        $venue = $this->venueWithSlug('kontakt');

        $this->dispatch(new ChangeVenueContact($venue->number(), $this->token($venue), ['phone', 'inquiryEmail', 'website', 'contactPerson', 'instagram', 'salutation'], '+41441234567', 'anfrage@beispiel.ch', 'https://beispiel.ch', 'Erika Muster', 'https://www.instagram.com/beispiel', ContactSalutation::Ms));

        $saved = $this->reload($venue);
        self::assertSame('+41441234567', $saved->phone());
        self::assertSame('anfrage@beispiel.ch', $saved->inquiryEmail());
        self::assertSame('https://beispiel.ch', $saved->website());
        self::assertSame('Erika Muster', $saved->contactPerson());
        self::assertSame(ContactSalutation::Ms, $saved->contactSalutation());
        self::assertSame('https://www.instagram.com/beispiel', $saved->instagram());
        $changes = (string) $this->connection->fetchOne("SELECT changes::text FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]);
        foreach (['41441234567', 'anfrage@', 'beispiel.ch', 'Erika', 'instagram.com'] as $value) {
            self::assertStringNotContainsString($value, $changes);
        }
    }

    public function test_create_writes_an_unpublished_cms_venue_and_one_audit_row(): void
    {
        $number = $this->dispatch(new CreateVenue('Neue Scheune', 150));

        self::assertIsInt($number);
        $venue = $this->reload($number);
        self::assertSame('Neue Scheune', $venue->name());
        self::assertSame(VenueStatus::Unpublished, $venue->status());
        self::assertSame(Package::Free, $venue->package());
        self::assertNull($venue->award());
        self::assertSame(150, $venue->capacityMax());
        self::assertNull($venue->town());
        self::assertNull($venue->canton());
        self::assertNotNull($venue->cmsEditedAt());
        self::assertSame(['slug' => 'neue-scheune', 'summary' => ''], $this->connection->fetchAssociative("SELECT slug, summary FROM venue_translations WHERE venue_id = ? AND locale = 'de'", [$venue->id()]));
        self::assertSame([['command' => RecordVenueCreated::class, 'changes' => ['name' => 'Neue Scheune']]], $this->auditRows($number));
        self::assertSame([], $this->purger()->venues);
        self::assertSame(0, $this->purger()->listings);
    }

    public function test_create_with_a_taken_name_gets_the_next_slug(): void
    {
        $this->venueWithSlug('schloss-au');

        $number = $this->dispatch(new CreateVenue('Schloss Au', 80));

        self::assertIsInt($number);
        self::assertSame('schloss-au-2', $this->slug($number));
    }

    public function test_a_failed_create_leaves_neither_the_venue_nor_the_audit_row(): void
    {
        $name = str_repeat('Langer Name ', 13); // 156 characters: venues.name is VARCHAR(150)
        $before = (int) $this->connection->fetchOne('SELECT count(*) FROM venues');

        try {
            $this->dispatch(new CreateVenue($name, 80));
            self::fail('The insert should have failed.');
        } catch (HandlerFailedException) {
        }

        self::assertSame($before, (int) $this->connection->fetchOne('SELECT count(*) FROM venues'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log WHERE command = ?', [RecordVenueCreated::class]));
    }

    public function test_publish_puts_a_complete_venue_online_and_purges(): void
    {
        $venue = $this->publishable();

        $this->dispatch(new PublishVenue($venue->number()));

        $saved = $this->reload($venue);
        self::assertSame(VenueStatus::Published, $saved->status());
        self::assertNotNull($saved->cmsEditedAt());
        self::assertSame([$venue->number()], $this->purger()->venues);
        self::assertSame(1, $this->purger()->listings);
        self::assertSame([['command' => PublishVenue::class, 'changes' => ['status' => 'published']]], $this->auditRows($venue->number()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function publishGaps(): iterable
    {
        yield 'summary' => ['summary'];
        yield 'main kind' => ['main_kind'];
        yield 'photo' => ['photo'];
    }

    #[DataProvider('publishGaps')]
    public function test_publish_names_each_gap_alone(string $gap): void
    {
        $venue = $this->publishable();
        match ($gap) {
            'summary' => $this->connection->executeStatement("UPDATE venue_translations SET summary = '  ' WHERE venue_id = ?", [$venue->id()]),
            'main_kind' => $this->connection->executeStatement('UPDATE venues SET main_kind = NULL WHERE id = ?', [$venue->id()]),
            'photo' => $this->connection->executeStatement('DELETE FROM venue_photos WHERE venue_id = ?', [$venue->id()]),
            default => self::fail($gap),
        };

        $violation = $this->violation(new PublishVenue($venue->number()));

        self::assertSame('venue.error.not_publishable', $violation->translationKey());
        self::assertSame([$gap], $violation->missing);
        self::assertSame(['count' => 1], $violation->parameters);
        self::assertSame(VenueStatus::Unpublished, $this->reload($venue)->status());
    }

    public function test_a_room_photo_is_no_gallery_photo(): void
    {
        $venue = $this->publishable();
        $this->connection->executeStatement('DELETE FROM venue_photos WHERE venue_id = ?', [$venue->id()]);
        $room = RoomFactory::createOne(['venue' => $venue]);
        VenuePhotoFactory::createOne(['venue' => $venue, 'room' => $room]);

        self::assertSame(['photo'], $this->violation(new PublishVenue($venue->number()))->missing);
    }

    public function test_unpublish_needs_nothing_and_publish_again_names_every_gap(): void
    {
        $venue = VenueFactory::createOne(['status' => VenueStatus::Published]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => 'importiert', 'summary' => '']);

        $this->dispatch(new UnpublishVenue($venue->number()));

        self::assertSame(VenueStatus::Unpublished, $this->reload($venue)->status());
        self::assertSame(['changes' => ['status' => 'unpublished']], array_intersect_key($this->auditRows($venue->number())[0], ['changes' => true]));
        $violation = $this->violation(new PublishVenue($venue->number()));
        self::assertSame(['summary', 'main_kind', 'photo'], $violation->missing);
        self::assertSame(['count' => 3], $violation->parameters);
    }

    /**
     * G15 (#65): the invoice task follows the package, so a publish answers nothing, the first publish of a venue
     * `CreateVenue` made included.
     */
    public function test_the_first_publish_of_a_created_venue_publishes_and_answers_nothing(): void
    {
        $number = $this->dispatch(new CreateVenue('Neue Scheune', 80));
        self::assertIsInt($number);
        $venue = $this->reload($number);
        $this->connection->executeStatement("UPDATE venue_translations SET summary = 'Eine Scheune.' WHERE venue_id = ?", [$venue->id()]);
        // `CreateVenue` made the venue, so no factory state reaches it.
        $this->connection->executeStatement('UPDATE venues SET main_kind = ? WHERE id = ?', [VenueKind::FarmBarn->value, $venue->id()]);
        VenuePhotoFactory::createOne(['venue' => $venue]);

        self::assertNull($this->dispatch(new PublishVenue($number)));
        self::assertTrue($this->reload($number)->isPublished());
    }

    public function test_publishing_an_online_venue_changes_nothing(): void
    {
        $venue = VenueFactory::createOne(['status' => VenueStatus::Published]);

        $this->dispatch(new PublishVenue($venue->number()));

        self::assertNull($this->reload($venue)->cmsEditedAt());
        self::assertSame([], $this->purger()->venues);
    }

    /**
     * The wedding card with the German texts only.
     *
     * @param array{ambience: ?string, partyNote: ?string, languagesOther?: ?string} $texts
     */
    private function weddingTexts(Venue $venue, array $texts): ChangeVenueWeddingFacts
    {
        return new ChangeVenueWeddingFacts($venue->number(), $this->token($venue), ['texts'], null, null, null, null, ['de' => $texts], [], null, null, null, null, null, null, null);
    }

    /**
     * The wedding card with everything empty but the given terms and numbers.
     *
     * @param array<string, list<string>> $terms
     */
    private function weddingFacts(Venue $venue, array $terms, ?int $corkageRappen = null, ?int $overnightRooms = null, ?int $parkingSpaces = null, ?bool $parkingFree = null): ChangeVenueWeddingFacts
    {
        return new ChangeVenueWeddingFacts($venue->number(), $this->token($venue), ['terms'], null, null, null, null, [], $terms, null, null, null, $corkageRappen, $overnightRooms, $parkingSpaces, $parkingFree);
    }

    /**
     * The terms card with a Haupt-Art only.
     *
     * @param array<string, string|null> $customKinds
     */
    private function kind(Venue $venue, ?VenueKind $mainKind, array $customKinds = []): ChangeVenueTerms
    {
        return new ChangeVenueTerms($venue->number(), $this->token($venue), ['mainKind'], [], [], $mainKind, false, $customKinds);
    }

    /**
     * @phpstan-impure
     */
    private function customKind(Venue $venue): ?string
    {
        return $this->translation($venue)->customKind();
    }

    /**
     * @phpstan-impure
     */
    private function languagesOther(Venue $venue): ?string
    {
        return $this->translation($venue)->languagesOther();
    }

    private function translation(Venue $venue): VenueTranslation
    {
        $venues = self::getContainer()->get(VenueRepository::class);
        self::assertInstanceOf(VenueRepository::class, $venues);

        return $venues->translationsByLocale($this->reload($venue))['de'];
    }

    private function venueWithSlug(string $slug, ?VenueKind $mainKind = null): Venue
    {
        $factory = null === $mainKind ? VenueFactory::new() : VenueFactory::new()->mainKind($mainKind);
        $venue = $factory->create(['status' => VenueStatus::Unpublished]);
        VenueTranslationFactory::createOne(['venue' => $venue, 'slug' => $slug, 'summary' => 'Ein Ort für die Hochzeit.']);

        return $venue;
    }

    /**
     * Offline, with a summary, a Haupt-Art and a gallery photo.
     */
    private function publishable(): Venue
    {
        $venue = $this->venueWithSlug('bereit', VenueKind::Castle);
        VenuePhotoFactory::createOne(['venue' => $venue]);

        return $venue;
    }

    /**
     * A refused save wrote nothing: the terms, the Haupt-Art and Apéro-Location are as before.
     *
     * @param list<string> $terms
     */
    private function assertTermsUntouched(Venue $venue, array $terms): void
    {
        self::assertSame($terms, $this->terms($venue));
        self::assertNull($this->connection->fetchOne('SELECT main_kind FROM venues WHERE id = ?', [$venue->id()]));
        self::assertFalse((bool) $this->connection->fetchOne('SELECT apero_location FROM venues WHERE id = ?', [$venue->id()]));
    }

    private function slug(Venue|int $venue): string
    {
        $number = $venue instanceof Venue ? $venue->number() : $venue;

        return (string) $this->connection->fetchOne("SELECT t.slug FROM venue_translations t JOIN venues v ON v.id = t.venue_id WHERE v.number = ? AND t.locale = 'de'", [$number]);
    }

    /**
     * @return list<string>
     */
    private function history(Venue $venue): array
    {
        /* @var list<string> */
        return $this->connection->fetchFirstColumn('SELECT slug FROM venue_slug_history WHERE venue_id = ? ORDER BY slug', [$venue->id()]);
    }

    /**
     * @return list<string> "<group>:<code>", a main term with `*`
     */
    private function terms(Venue $venue): array
    {
        /* @var list<string> */
        return $this->connection->fetchFirstColumn(
            "SELECT term_group || ':' || term_code || CASE WHEN is_main THEN '*' ELSE '' END AS t FROM venue_terms WHERE venue_id = ? ORDER BY t",
            [$venue->id()],
        );
    }
}
