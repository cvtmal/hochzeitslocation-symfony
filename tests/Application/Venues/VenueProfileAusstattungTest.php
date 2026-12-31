<?php

declare(strict_types=1);

namespace App\Tests\Application\Venues;

use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * #79 (R-14): the new «Ausstattung» fields on the profile. A Standard profile shows all of them; a Gratis profile
 * hides the "Standard" ones (Tischformen, candles, fireworks, confetti, the drinks flat rate, the external caterer's
 * fee, the offer) and keeps the others (Live-Band, Paar und Service, the hotel, "verlängerbar"). The billing details
 * are never on a public page.
 */
final class VenueProfileAusstattungTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;

    private const string URL = '/location/'.DetailVenues::FULL_SLUG;
    private const string OFFER = 'Nov.–März −20 % auf die Saalmiete';

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_a_standard_profile_shows_every_ausstattung_field(): void
    {
        $this->venue(Package::Standard);

        $crawler = $this->page();

        $wedding = $this->facts($crawler->filter('.venue-wedding'));
        self::assertSame('Runde Tische Lange Tafel', $wedding['Tischformen']);
        self::assertSame('Live-Band möglich (Starkstrom) Kerzen erlaubt Konfetti / Reis werfen erlaubt', $wedding['Feier und Regeln']);
        self::assertSame('Raum zum Umziehen für das Paar Hochzeitskoordinator vor Ort', $wedding['Paar und Service']);
        self::assertSame('Hotel in der Nähe: 2.5 km', $wedding['Übernachtung']);
        self::assertStringContainsString('Getränkepauschale möglich', $wedding['Essen']);
        self::assertStringContainsString('Sperrstunde 02:00 Uhr, verlängerbar', $wedding['Party und Sperrstunde']);
        self::assertSame(
            ['Tischformen', 'Trauung', 'Party und Sperrstunde', 'Feier und Regeln', 'Ausstattung', 'Übernachtung', 'Paar und Service'],
            array_values(array_intersect(array_keys($wedding), ['Tischformen', 'Trauung', 'Party und Sperrstunde', 'Feier und Regeln', 'Ausstattung', 'Übernachtung', 'Paar und Service'])),
            'rows in the order of the section',
        );

        self::assertSame('CHF 800', $this->facts($crawler->filter('.venue-prices'))['Gebühr für eigenen Caterer']);

        $offer = $crawler->filter('section.venue-offer');
        self::assertCount(1, $offer);
        self::assertSame('Aktuelles Angebot', $offer->filter('h2')->text());
        self::assertSame(['Angebot' => self::OFFER, 'Gültig' => 'vom 01.11.2026 bis 31.03.2099'], $this->facts($offer));
        self::assertSame(1, $crawler->filter('.venue-content > section.venue-prices + section.venue-offer')->count(), 'the offer follows the prices');
    }

    public function test_a_gratis_profile_hides_the_standard_fields_and_keeps_the_others(): void
    {
        $this->venue(Package::Free);

        $crawler = $this->page();
        $html = (string) $this->client->getResponse()->getContent();

        foreach (['Tischformen', 'Runde Tische', 'Kerzen erlaubt', 'Konfetti', 'Getränkepauschale', 'Gebühr für eigenen Caterer', 'Aktuelles Angebot', 'Nov.–März'] as $needle) {
            self::assertStringNotContainsString($needle, $html, $needle);
        }
        self::assertCount(0, $crawler->filter('.venue-offer'));

        $wedding = $this->facts($crawler->filter('.venue-wedding'));
        self::assertSame('Live-Band möglich (Starkstrom)', $wedding['Feier und Regeln']);
        self::assertSame('Raum zum Umziehen für das Paar Hochzeitskoordinator vor Ort', $wedding['Paar und Service']);
        self::assertSame('Hotel in der Nähe: 2.5 km', $wedding['Übernachtung']);
        self::assertStringContainsString('Sperrstunde 02:00 Uhr, verlängerbar', $wedding['Party und Sperrstunde']);
    }

    public function test_an_expired_offer_is_not_on_the_profile(): void
    {
        $this->venue(Package::Premium, '2019-11-01', '2020-03-31');

        $crawler = $this->page();

        self::assertCount(0, $crawler->filter('.venue-offer'));
        self::assertStringNotContainsString(self::OFFER, (string) $this->client->getResponse()->getContent());
        self::assertCount(1, $crawler->filter('.venue-prices'), 'the rest of the Standard fields stay');
    }

    public function test_neither_the_profile_nor_its_twin_shows_the_billing_details(): void
    {
        $this->venue(Package::Premium);

        foreach ([self::URL, self::URL.'.md'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $body = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString(self::OFFER, $body, $url.' is the full profile');
            foreach ([DetailVenues::BILLING_NAME, 'Postfach 4711'] as $needle) {
                self::assertStringNotContainsString($needle, $body, $url.': '.$needle);
            }
        }
    }

    private function venue(Package $package, string $offerFrom = '2026-11-01', string $offerUntil = '2099-03-31'): void
    {
        $venue = DetailVenues::withPricesAndLists($this->em, DetailVenues::full($this->em));
        $venue->changePackage($package, null);
        DetailVenues::withAusstattung($this->em, $venue, $offerFrom, $offerUntil);
    }

    private function page(): Crawler
    {
        $crawler = $this->client->request('GET', self::URL);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return array<string, string>
     */
    private function facts(Crawler $section): array
    {
        self::assertCount(1, $section);
        $facts = [];
        foreach ($section->filter('.venue-facts__row') as $row) {
            $row = new Crawler($row);
            $facts[$row->filter('dt')->text()] = $row->filter('dd')->text();
        }

        return $facts;
    }

    /**
     * #96 «Done when»: the note to the team is in no public response.
     */
    public function test_neither_the_profile_nor_its_twin_shows_the_note_to_the_team(): void
    {
        $this->venue(Package::Premium);
        $this->contactExtras();

        foreach ([self::URL, self::URL.'.md'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseIsSuccessful();
            $body = (string) $this->client->getResponse()->getContent();
            self::assertStringContainsString(DetailVenues::LANGUAGES_OTHER, $body, $url.' is the full profile');
            self::assertStringNotContainsString('Seerose', $body, $url);
            self::assertStringNotContainsString('vor dem Aufschalten', $body, $url);
        }
    }

    public function test_the_own_words_stand_in_place_of_besondere_location_and_the_meta_description_keeps_the_fixed_kind(): void
    {
        $this->venue(Package::Standard);
        $this->contactExtras();
        $this->connection->executeStatement('UPDATE venue_translations SET meta_description = NULL');

        $crawler = $this->page();

        self::assertSame(DetailVenues::CUSTOM_KIND, $crawler->filter('.venue-head__facts li')->first()->text());
        self::assertSame(DetailVenues::CUSTOM_KIND.' Villa & Herrenhaus', $this->facts($crawler->filter('.venue-facts'))['Art']);
        self::assertStringNotContainsString('Besondere Location', $crawler->filter('.venue-content')->text());
        self::assertStringContainsString('Besondere Hochzeitslocation', (string) $crawler->filter('meta[name="description"]')->attr('content'));
        self::assertSame('Deutsch Englisch '.DetailVenues::LANGUAGES_OTHER, $this->facts($crawler->filter('.venue-wedding'))['Sprachen']);

        $card = $this->client->request('GET', '/locations')->filter('article.card')->first()->text();
        self::assertStringContainsString('Besondere Location', $card);
        self::assertStringNotContainsString('Seilbahnstation', $card);
    }

    public function test_the_further_languages_show_alone_and_never_on_a_gratis_profile(): void
    {
        $this->venue(Package::Standard);
        $venue = $this->contactExtras();
        $this->connection->executeStatement("DELETE FROM venue_terms WHERE term_group = 'language'");

        self::assertSame(DetailVenues::LANGUAGES_OTHER, $this->facts($this->page()->filter('.venue-wedding'))['Sprachen']);

        $venue->changePackage(Package::Free, null);
        $this->em->flush();
        $crawler = $this->page();
        self::assertStringNotContainsString('Rätoromanisch', (string) $this->client->getResponse()->getContent());
        self::assertSame(DetailVenues::CUSTOM_KIND, $crawler->filter('.venue-head__facts li')->first()->text(), 'the kind shows on every package');
    }

    private function contactExtras(): Venue
    {
        $venue = $this->em->getRepository(Venue::class)->findOneBy(['name' => 'Schloss Seeblick']);
        self::assertInstanceOf(Venue::class, $venue);

        return DetailVenues::withContactExtras($this->em, $venue);
    }
}
