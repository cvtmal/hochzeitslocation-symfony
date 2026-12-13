<?php

declare(strict_types=1);

namespace App\Tests\Integration\Venues;

use App\Factory\VenueTermFactory;
use App\Shared\Translation\TranslationJoin;
use App\Tests\Integration\Search\ListingQueryTest;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ReadModel\VenueDetail;
use App\Venues\ReadModel\VenueDetailQuery;
use App\Venues\Twig\VenueFaqExtension;
use App\Venues\ValueObject\OwnCatering;
use App\Venues\ValueObject\TermGroup;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Translation\TranslatorInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The 8 «Location-Profil» questions (#69, D4/D5): only answered ones, in order, never a guessed "nein".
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
        $this->query = new VenueDetailQuery($this->connection, new TranslationJoin($locale), $locale, $translator);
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
            ['question' => 'Wie viele Gäste passen in Schloss Seeblick?', 'answer' => "50–300 Gäste. 1'200 Plätze sitzend. 1'500 Plätze stehend zum Apéro."],
            ['question' => 'Wo liegt Schloss Seeblick?', 'answer' => 'Seestrasse 1, '.$venue->zip().' Zürich. Kanton Zürich. Regionen: '.$names['zuerichsee'].', '.$names['zuerich'].'. 0.9 km bis Bahnhof Zürich Stadelhofen.'],
            ['question' => 'Kann man in Schloss Seeblick zivil oder frei heiraten?', 'answer' => 'Freie Trauung drinnen.'],
            ['question' => 'Gibt es in Schloss Seeblick eine Sperrstunde?', 'answer' => 'Sperrstunde 02:00 Uhr.'],
            ['question' => 'Was kostet eine Hochzeit in Schloss Seeblick?', 'answer' => 'Preisniveau Mittel. Frag die Offerte direkt bei der Location an.'],
            ['question' => 'Ist eigenes Catering in Schloss Seeblick erlaubt?', 'answer' => 'Ja, eigenes Catering ist möglich.'],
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

    public function test_a_fixed_caterer_is_a_no_and_wins_over_external_caterers(): void
    {
        $venue = DetailVenues::minimal();
        $venue->answerFaq(OwnCatering::FixedCaterer, null);
        $this->em->flush();
        VenueTermFactory::new()->term(TermGroup::Amenity, 'external_caterers')->create(['venue' => $venue]);

        self::assertSame('Nein, die Location arbeitet mit einem festen Caterer.', $this->answer($venue, 'Ist eigenes Catering in Gartenhaus Minimal erlaubt?'));
    }

    public function test_external_caterers_alone_are_a_yes(): void
    {
        $venue = DetailVenues::minimal();
        VenueTermFactory::new()->term(TermGroup::Amenity, 'external_caterers')->create(['venue' => $venue]);

        self::assertSame('Ja, externe Caterer sind erlaubt.', $this->answer($venue, 'Ist eigenes Catering in Gartenhaus Minimal erlaubt?'));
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
        foreach (['civil_ceremony', 'free_ceremony', 'registry_office', 'chapel', 'church_nearby'] as $code) {
            VenueTermFactory::new()->term(TermGroup::Ceremony, $code)->create(['venue' => $venue]);
        }

        self::assertSame(
            'Zivile Trauung möglich. Freie Trauung drinnen. Trauort: Kirche in Gehdistanz, Offizielles Standesamt-Lokal, Kapelle / Kirche vor Ort.',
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

    public function test_overnight_and_parking_terms_answer_yes(): void
    {
        $venue = DetailVenues::minimal();
        VenueTermFactory::new()->term(TermGroup::Amenity, 'overnight')->create(['venue' => $venue]);
        VenueTermFactory::new()->term(TermGroup::Amenity, 'parking_area')->create(['venue' => $venue]);

        self::assertSame('Ja, du kannst vor Ort übernachten.', $this->answer($venue, 'Kann man in Gartenhaus Minimal übernachten?'));
        self::assertSame('Ja, es gibt Parkplätze.', $this->answer($venue, 'Gibt es Parkplätze bei Gartenhaus Minimal?'));
    }

    public function test_a_parking_term_with_a_text_says_yes_then_the_text(): void
    {
        $venue = DetailVenues::minimal('remise-mit-parking', 'Remise');
        $this->connection->executeStatement("UPDATE venue_translations SET parking_text = '20 Plätze' WHERE venue_id = ?", [$venue->id()]);
        VenueTermFactory::new()->term(TermGroup::Amenity, 'parking')->create(['venue' => $venue]);

        self::assertSame('Ja. 20 Plätze', $this->answer($venue, 'Gibt es Parkplätze bei Remise?'));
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
