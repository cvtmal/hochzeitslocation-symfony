<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\RoomFactory;
use App\Factory\RoomTranslationFactory;
use App\Factory\VenueTermFactory;
use App\Shared\Translation\TranslationJoin;
use App\Tests\Integration\Search\ListingQueryTest;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ReadModel\VenueDetail;
use App\Venues\ReadModel\VenueDetailQuery;
use App\Venues\Twig\VenueFaqExtension;
use App\Venues\ValueObject\Catering;
use App\Venues\ValueObject\Package;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The 8 «Location-Profil» questions (#69, D4/D5): only answered ones, in order, never a guessed "nein".
 * #83: catering from `catering`, overnight and parking with their numbers, no seated sentence, and the
 * daylight row derived from the rooms (VenueDetail::daylight()).
 */
final class VenueFaqTest extends KernelTestCase
{
    use Factories;

    private EntityManagerInterface $em;
    private Connection $connection;
    private VenueDetailQuery $query;
    private VenueFaqExtension $faq;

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
        $faq = self::getContainer()->get(VenueFaqExtension::class);
        self::assertInstanceOf(VenueFaqExtension::class, $faq);
        $this->faq = $faq;
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_full_venue_answers_its_questions_in_order(): void
    {
        $venue = DetailVenues::full($this->em);
        $this->addRegions($venue, 'zuerichsee', ['zuerichsee', 'zuerich']);
        $names = $this->connection->fetchAllKeyValue("SELECT slug, name FROM regions WHERE slug IN ('zuerichsee', 'zuerich')");

        self::assertSame([
            ['question' => 'Wie viele Gäste passen in Schloss Seeblick?', 'answer' => "50–300 Gäste. 1'500 Plätze stehend zum Apéro."],
            ['question' => 'Wo liegt Schloss Seeblick?', 'answer' => 'Seestrasse 1, '.$venue->zip().' Zürich. Kanton Zürich. Regionen: '.$names['zuerichsee'].', '.$names['zuerich'].'. 0.9 km bis Bahnhof Zürich Stadelhofen.'],
            ['question' => 'Kann man in Schloss Seeblick zivil oder frei heiraten?', 'answer' => 'Freie Trauung drinnen.'],
            ['question' => 'Gibt es in Schloss Seeblick eine Sperrstunde?', 'answer' => 'Sperrstunde 02:00 Uhr.'],
            ['question' => 'Was kostet eine Hochzeit in Schloss Seeblick?', 'answer' => 'Preisniveau Mittel. Frag die Offerte direkt bei der Location an.'],
            ['question' => 'Ist eigenes Catering in Schloss Seeblick erlaubt?', 'answer' => 'Ja, neben dem hauseigenen Catering kannst du einen eigenen Caterer mitbringen.'],
            ['question' => 'Gibt es Parkplätze bei Schloss Seeblick?', 'answer' => '100 Parkplätze (kostenlos)'],
        ], $this->faqOf($venue));
    }

    public function test_a_minimal_venue_answers_only_capacity_and_place(): void
    {
        $venue = DetailVenues::minimal();

        self::assertSame([
            ['question' => 'Wie viele Gäste passen in Gartenhaus Minimal?', 'answer' => 'Bis 80 Gäste.'],
            ['question' => 'Wo liegt Gartenhaus Minimal?', 'answer' => $venue->zip().' Bern. Kanton Bern.'],
        ], $this->faqOf($venue));
    }

    public function test_a_venue_without_a_place_answers_only_capacity(): void
    {
        $venue = DetailVenues::withoutPlace();

        self::assertSame(['Wie viele Gäste passen in Wiesenhof Ohne Ort?'], array_column($this->faqOf($venue), 'question'));
    }

    public function test_a_liechtenstein_venue_reads_without_kanton_and_one_region_is_singular(): void
    {
        $venue = DetailVenues::inCantonOnly(cantonCode: 'li');
        $this->addRegions($venue, 'liechtenstein', ['liechtenstein']);
        $name = $this->connection->fetchOne("SELECT name FROM regions WHERE slug = 'liechtenstein'");

        self::assertSame('Liechtenstein. Region: '.$name.'.', $this->answer($venue, 'Wo liegt Scheune Nur Kanton?'));
    }

    /**
     * @return iterable<string, array{Catering, string}>
     */
    public static function caterings(): iterable
    {
        yield 'in-house only' => [Catering::InHouse, 'Nein, das Catering kommt von der Location selbst.'];
        yield 'in-house or own' => [Catering::InHouseOrOwn, 'Ja, neben dem hauseigenen Catering kannst du einen eigenen Caterer mitbringen.'];
        yield 'own only' => [Catering::OwnOnly, 'Ja, du bringst deinen eigenen Caterer mit.'];
        yield 'fixed partner' => [Catering::FixedPartner, 'Nein, die Location arbeitet mit einem festen Partner-Caterer.'];
    }

    #[DataProvider('caterings')]
    public function test_the_catering_answer_follows_the_catering(Catering $catering, string $answer): void
    {
        $venue = DetailVenues::minimal();
        $venue->describeCatering($catering, null);
        $this->em->flush();

        self::assertSame($answer, $this->answer($venue, 'Ist eigenes Catering in Gartenhaus Minimal erlaubt?'));
    }

    public function test_without_a_catering_there_is_no_catering_question(): void
    {
        $venue = DetailVenues::minimal();

        self::assertNull($this->answer($venue, 'Ist eigenes Catering in Gartenhaus Minimal erlaubt?'));
    }

    public function test_without_ceremony_terms_there_is_no_ceremony_question(): void
    {
        $venue = DetailVenues::minimal();
        VenueTermFactory::new()->term(TermGroup::Ceremony, 'rain_alternative')->create(['venue' => $venue]);

        $questions = array_column($this->faqOf($venue), 'question');

        self::assertNotContains('Kann man in Gartenhaus Minimal zivil oder frei heiraten?', $questions);
        self::assertStringNotContainsString('Nein', implode(' ', array_column($this->faqOf($venue), 'answer')));
    }

    public function test_ceremony_terms_give_sentences_then_the_places(): void
    {
        $venue = DetailVenues::minimal();
        foreach (['civil_ceremony', 'free_ceremony', 'free_ceremony_outdoor', 'registry_office', 'chapel', 'church_nearby'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Ceremony, $code)->create(['venue' => $venue]);
        }

        self::assertSame(
            'Zivile Trauung möglich. Freie Trauung drinnen. '.$this->label('term.ceremony.free_ceremony_outdoor').'. Trauort: Kirche in Gehdistanz, Offizielles Standesamt-Lokal, Kapelle / Kirche vor Ort.',
            $this->answer($venue, 'Kann man in Gartenhaus Minimal zivil oder frei heiraten?'),
        );
    }

    public function test_a_curfew_without_a_time_is_stated_as_such(): void
    {
        $venue = DetailVenues::minimal();
        $venue->describePartyRules(null, true, null, null);
        $this->em->flush();

        self::assertSame('Sperrstunde vorhanden.', $this->answer($venue, 'Gibt es in Gartenhaus Minimal eine Sperrstunde?'));
    }

    public function test_no_curfew_is_an_answer(): void
    {
        $venue = DetailVenues::minimal();
        $venue->describePartyRules(null, false, null, null);
        $this->em->flush();

        self::assertSame('Keine Sperrstunde.', $this->answer($venue, 'Gibt es in Gartenhaus Minimal eine Sperrstunde?'));
    }

    public function test_an_outdoor_free_ceremony_alone_answers_the_question(): void
    {
        $venue = DetailVenues::minimal();
        VenueTermFactory::new()->term(TermGroup::Ceremony, 'free_ceremony_outdoor')->create(['venue' => $venue]);

        self::assertSame($this->label('term.ceremony.free_ceremony_outdoor').'.', $this->answer($venue, 'Kann man in Gartenhaus Minimal zivil oder frei heiraten?'));
    }

    public function test_overnight_and_parking_terms_answer_yes(): void
    {
        $venue = DetailVenues::minimal();
        VenueTermFactory::new()->term(TermGroup::Amenity, 'overnight')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Amenity, 'parking')->create(['venue' => $venue]);

        self::assertSame('Ja, du kannst vor Ort übernachten.', $this->answer($venue, 'Kann man in Gartenhaus Minimal übernachten?'));
        self::assertSame('Ja, es gibt Parkplätze.', $this->answer($venue, 'Gibt es Parkplätze bei Gartenhaus Minimal?'));
    }

    public function test_the_overnight_answer_names_the_rooms(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changeOvernightRooms(1200);
        $this->em->flush();
        VenueTermFactory::new()->term(TermGroup::Amenity, 'overnight')->create(['venue' => $venue]);

        self::assertSame("Ja, du kannst vor Ort übernachten, es gibt 1'200 Zimmer.", $this->answer($venue, 'Kann man in Gartenhaus Minimal übernachten?'));
    }

    public function test_without_the_tick_and_rooms_there_is_no_overnight_question(): void
    {
        $venue = DetailVenues::minimal();

        self::assertNull($this->answer($venue, 'Kann man in Gartenhaus Minimal übernachten?'));
        self::assertNull($this->answer($venue, 'Gibt es Parkplätze bei Gartenhaus Minimal?'));
    }

    /**
     * @return iterable<string, array{int, ?bool, ?string, string}>
     */
    public static function parkings(): iterable
    {
        yield 'spaces, free' => [40, true, null, 'Ja, es gibt 40 Parkplätze. Die Parkplätze sind gratis.'];
        yield 'one space, paid' => [1, false, null, 'Ja, es gibt 1 Parkplatz. Die Parkplätze sind kostenpflichtig.'];
        yield 'spaces, free unknown, a text' => [40, null, 'Vor dem Haus', 'Ja, es gibt 40 Parkplätze. Vor dem Haus'];
    }

    #[DataProvider('parkings')]
    public function test_the_parking_answer_names_spaces_and_whether_free(int $spaces, ?bool $free, ?string $text, string $answer): void
    {
        $venue = DetailVenues::minimal();
        $venue->describeParking($spaces, $free);
        $this->em->flush();
        VenueTermFactory::new()->term(TermGroup::Amenity, 'parking')->create(['venue' => $venue]);
        $this->connection->executeStatement('UPDATE venue_translations SET parking_text = ? WHERE venue_id = ?', [$text, $venue->id()]);

        self::assertSame($answer, $this->answer($venue, 'Gibt es Parkplätze bei Gartenhaus Minimal?'));
    }

    public function test_free_parking_without_a_number_says_yes_then_free(): void
    {
        $venue = DetailVenues::minimal();
        $venue->describeParking(null, true);
        $this->em->flush();
        VenueTermFactory::new()->term(TermGroup::Amenity, 'parking')->create(['venue' => $venue]);

        self::assertSame('Ja, es gibt Parkplätze. Die Parkplätze sind gratis.', $this->answer($venue, 'Gibt es Parkplätze bei Gartenhaus Minimal?'));
    }

    public function test_a_parking_text_without_the_tick_is_the_whole_answer(): void
    {
        $venue = DetailVenues::minimal();
        $this->connection->executeStatement("UPDATE venue_translations SET parking_text = 'Im Dorf' WHERE venue_id = ?", [$venue->id()]);

        self::assertSame('Im Dorf', $this->answer($venue, 'Gibt es Parkplätze bei Gartenhaus Minimal?'));
    }

    public function test_the_seated_number_is_gone_from_the_guests_answer(): void
    {
        $venue = DetailVenues::minimal();
        $venue->changeStandingCapacity(90);
        $this->em->flush();

        self::assertSame('Bis 80 Gäste. 90 Plätze stehend zum Apéro.', $this->answer($venue, 'Wie viele Gäste passen in Gartenhaus Minimal?'));
    }

    /**
     * @return iterable<string, array{list<?bool>, ?bool}>
     */
    public static function daylights(): iterable
    {
        yield 'any room yes' => [[false, null, true], true];
        yield 'every room no' => [[false, false], false];
        yield 'no and unknown' => [[false, null], null];
        yield 'all unknown' => [[null], null];
        yield 'no room' => [[], null];
    }

    /**
     * @param list<?bool> $rooms
     */
    #[DataProvider('daylights')]
    public function test_the_daylight_row_is_derived_from_the_rooms(array $rooms, ?bool $daylight): void
    {
        $venue = DetailVenues::minimal();
        $venue->changePackage(Package::Standard, null);
        $this->em->flush();
        foreach ($rooms as $i => $roomDaylight) {
            $room = RoomFactory::createOne(['venue' => $venue, 'position' => $i + 1, 'daylight' => $roomDaylight]);
            RoomTranslationFactory::createOne(['room' => $room, 'name' => 'Raum '.($i + 1)]);
        }

        $detail = $this->detail($venue);

        self::assertSame($daylight, $detail->daylight());
        self::assertNotContains('Tageslicht?', array_column($this->faq->faq($detail), 'question'));
    }

    public function test_a_parking_term_with_a_text_says_yes_then_the_text(): void
    {
        $venue = DetailVenues::minimal('remise-mit-parking', 'Remise');
        $this->connection->executeStatement("UPDATE venue_translations SET parking_text = '20 Plätze' WHERE venue_id = ?", [$venue->id()]);
        VenueTermFactory::new()->term(TermGroup::Amenity, 'parking')->create(['venue' => $venue]);

        self::assertSame('Ja. 20 Plätze', $this->answer($venue, 'Gibt es Parkplätze bei Remise?'));
    }

    private function label(string $key): string
    {
        $translator = self::getContainer()->get('translator');
        self::assertInstanceOf(TranslatorInterface::class, $translator);

        return $translator->trans($key, [], 'venues');
    }

    /**
     * @param list<string> $slugs
     */
    private function addRegions(Venue $venue, string $primary, array $slugs): void
    {
        $this->connection->executeStatement(
            "INSERT INTO venue_regions (venue_id, region_id, source, is_primary) SELECT :venue, id, 'rule', slug = :primary FROM regions WHERE slug IN (:slugs)",
            ['venue' => $venue->id(), 'primary' => $primary, 'slugs' => $slugs],
            ['slugs' => ArrayParameterType::STRING],
        );
    }

    /**
     * @return list<array{question: string, answer: string}>
     */
    private function faqOf(Venue $venue): array
    {
        return $this->faq->faq($this->detail($venue));
    }

    private function answer(Venue $venue, string $question): ?string
    {
        foreach ($this->faqOf($venue) as $item) {
            if ($item['question'] === $question) {
                return $item['answer'];
            }
        }

        return null;
    }

    private function detail(Venue $venue): VenueDetail
    {
        $detail = $this->query->detail($venue->number(), 'de');
        self::assertNotNull($detail);

        return $detail;
    }
}
