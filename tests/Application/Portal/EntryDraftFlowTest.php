<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Cms\Form\VenueTermsData;
use App\Cms\ReadModel\VenueEditQuery;
use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Portal\Entity\PortalUser;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Portal\PortalSession;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * Chapter 1 of the entry flow (#97) before the location exists: the pages as a browser without scripts submits them.
 */
final class EntryDraftFlowTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession;

    private const string START = '/konto/eintragen';
    private const string NEXT = 'Weiter';
    private const string LEAVE = 'Speichern & beenden';
    private const string NAME = 'Seehaus Meilen';
    private const string TOWN = '8706 Meilen';
    private const string NEEDED = 'Name, Ort und «Höchstens» brauchen wir, damit es weitergeht.';
    private const string TOO_MANY = 'Du hast bereits 10 unfertige Locations. Schliesse eine davon ab oder schreib uns.';
    private const array GUESTS = ['capacityMin' => '20', 'capacityIdealMin' => '60', 'capacityIdealMax' => '100', 'capacityMax' => '120', 'usage' => 'exclusive'];

    public function test_the_first_screen_links_to_the_search_for_an_existing_location(): void
    {
        $this->logInAsManager();

        $page = $this->client->request('GET', self::START);

        self::assertSame('/konto/locations/suchen', $page->selectLink('Deine Location gibt es schon? Suche sie.')->attr('href'));
    }

    public function test_chapter_one_ends_at_chapter_two_with_every_value(): void
    {
        $this->logInAsManager();

        $page = $this->start();
        self::assertSame('Was für eine Location ist es?', $page->filter('h1')->text());
        $page = $this->pressTo('lage', $page, ['mainKind' => 'villa']);
        $page = $this->pressTo('adresse', $page, ['mainSetting' => 'lake']);
        $page = $this->pressTo('gaeste', $page, ['name' => self::NAME, 'street' => 'Seestrasse 1', 'town' => self::TOWN]);
        self::assertSame(0, $this->rows('venues'), 'nothing exists before the chapter ends');
        $this->press($page, self::NEXT, self::GUESTS);

        $number = $this->connection->fetchOne('SELECT number FROM venues WHERE name = ?', [self::NAME]);
        self::assertIsInt($number);
        self::assertResponseRedirects('/konto/locations/'.$number.'/eintragen/kapitel/2', Response::HTTP_SEE_OTHER);

        $page = $this->client->followRedirect();
        self::assertSame('Zeig, was deine Location besonders macht', $page->filter('h1')->text());
        $page = $this->client->click($page->filter('.entry__next')->link());
        self::assertResponseIsSuccessful();
        self::assertStringEndsWith('/konto/locations/'.$number.'/eintragen/trauung', (string) $page->getUri());

        self::assertSame([
            'main_kind' => 'villa',
            'street' => 'Seestrasse 1',
            'zip' => '8706',
            'capacity_min' => 20,
            'capacity_ideal_min' => 60,
            'capacity_ideal_max' => 100,
            'capacity_max' => 120,
            'status' => 'unpublished',
        ], $this->connection->fetchAssociative('SELECT main_kind, street, zip, capacity_min, capacity_ideal_min, capacity_ideal_max, capacity_max, status FROM venues WHERE number = ?', [$number]));
        $edits = self::getContainer()->get(VenueEditQuery::class);
        self::assertInstanceOf(VenueEditQuery::class, $edits);
        $edit = $edits->find($number);
        self::assertNotNull($edit);
        self::assertSame('lake', VenueTermsData::from($edit)->mainSetting);
        self::assertSame(['exclusive'], $edit->terms['usage']);
        self::assertSame(0, $this->rows('portal_entry_drafts'));
    }

    public function test_leaving_on_lage_and_coming_back_opens_lage_with_the_art_kept(): void
    {
        $this->logInAsManager();
        $page = $this->pressTo('lage', $this->start(), ['mainKind' => 'castle']);
        $lage = $page->getUri();

        $this->press($page, self::LEAVE, ['mainSetting' => 'forest']);

        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        $overview = $this->client->followRedirect();
        self::assertSelectorTextContains('.toast__message', 'Gespeichert. Du kannst später genau hier weitermachen.');
        self::assertSame('Noch ohne Namen', $overview->filter('.venue-widget__name')->text());

        $page = $this->client->click($overview->selectLink('Weiter eintragen')->link());
        self::assertSame($lage, $page->getUri());
        self::assertSame('forest', $page->filter('input[name="entry[mainSetting]"][checked]')->attr('value'));

        $page = $this->client->click($page->selectLink('Zurück')->link());
        self::assertSame('castle', $page->filter('input[name="entry[mainKind]"][checked]')->attr('value'));
    }

    public function test_without_a_name_the_chapter_leads_back_to_the_name(): void
    {
        $this->logInAsManager();
        $page = $this->pressTo('gaeste', $this->screen('adresse'), ['town' => self::TOWN]);

        $this->press($page, self::NEXT, self::GUESTS);

        self::assertResponseRedirects($this->path('adresse').'?missing=1', Response::HTTP_SEE_OTHER);
        $page = $this->client->followRedirect();
        self::assertSame(self::NEEDED, $page->filter('[role="alert"]')->text());
        self::assertSame(self::TOWN, $page->filter('input[name="entry[town]"]')->attr('value'));
        self::assertSame(0, $this->rows('venues'));

        // The numbers were kept, so with the name the chapter ends.
        $page = $this->pressTo('gaeste', $page, ['name' => self::NAME]);
        self::assertSame('120', $page->filter('input[name="entry[capacityMax]"]')->attr('value'));
        $this->press($page, self::NEXT);
        self::assertSame(1, $this->rows('venues'));
    }

    public function test_without_a_town_the_chapter_leads_back_too(): void
    {
        $this->logInAsManager();
        $page = $this->pressTo('gaeste', $this->screen('adresse'), ['name' => self::NAME]);

        $this->press($page, self::NEXT, self::GUESTS);

        self::assertResponseRedirects($this->path('adresse').'?missing=1', Response::HTTP_SEE_OTHER);
        self::assertSame(0, $this->rows('venues'));
    }

    public function test_without_a_maximum_the_last_screen_refuses_and_keeps_the_rest(): void
    {
        $this->logInAsManager();
        $page = $this->pressTo('gaeste', $this->screen('adresse'), ['name' => self::NAME, 'town' => self::TOWN]);

        $page = $this->press($page, self::NEXT, ['capacityMin' => '20']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString(self::NEEDED, $page->filter('#entry-form')->text());
        self::assertSame('true', $page->filter('input[name="entry[capacityMax]"]')->attr('aria-invalid'));
        self::assertSame('20', $this->screen('gaeste')->filter('input[name="entry[capacityMin]"]')->attr('value'));
        self::assertSame(0, $this->rows('venues'));
    }

    public function test_an_ideal_range_above_the_maximum_is_refused_and_not_saved(): void
    {
        $this->logInAsManager();

        $page = $this->press($this->screen('gaeste'), self::LEAVE, ['capacityIdealMax' => '130'] + self::GUESTS);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('true', $page->filter('input[name="entry[capacityIdealMax]"]')->attr('aria-invalid'));
        self::assertSame('{}', $this->answers());
    }

    public function test_the_eleventh_entry_is_refused(): void
    {
        $this->unfinished($this->logInAsManager(), 10);

        $page = $this->press($this->client->request('GET', self::START), self::NEXT);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(self::TOO_MANY, $page->filter('[role="alert"]')->text());
        self::assertSame(0, $this->rows('portal_entry_drafts'));
    }

    public function test_a_draft_that_became_the_eleventh_creates_nothing_and_stays(): void
    {
        $manager = $this->logInAsManager();
        $page = $this->pressTo('gaeste', $this->screen('adresse'), ['name' => self::NAME, 'town' => self::TOWN]);
        $this->unfinished($manager, 10);

        $page = $this->press($page, self::NEXT, self::GUESTS);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString(self::TOO_MANY, $page->filter('#entry-form')->text());
        self::assertSame([10, 1], [$this->rows('venues'), $this->rows('portal_entry_drafts')]);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function emptyScreens(): iterable
    {
        yield 'Art' => ['art', 'lage'];
        yield 'Lage' => ['lage', 'adresse'];
        yield 'Adresse' => ['adresse', 'gaeste'];
        yield 'Gäste: the end of the chapter asks for the name' => ['gaeste', 'adresse?missing=1'];
    }

    #[DataProvider('emptyScreens')]
    public function test_every_screen_can_be_left_empty(string $screen, string $next): void
    {
        $this->logInAsManager();

        $this->press($this->screen($screen), self::NEXT);
        self::assertResponseRedirects($this->path($next), Response::HTTP_SEE_OTHER);

        $this->press($this->screen($screen), self::LEAVE);
        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        self::assertSame($screen, $this->connection->fetchOne('SELECT current_screen FROM portal_entry_drafts'));
        self::assertSame('{}', $this->answers());
    }

    public function test_an_unused_draft_is_taken_up_again(): void
    {
        $this->logInAsManager();

        $first = $this->start()->getUri();

        self::assertSame($first, $this->start()->getUri());
        self::assertSame(1, $this->rows('portal_entry_drafts'));
    }

    public function test_another_managers_draft_does_not_open(): void
    {
        $this->logInAsManager();
        $page = $this->start();
        $this->client->getCookieJar()->clear();
        $this->logInAsManager();

        foreach (['', '/art', '/adresse'] as $suffix) {
            $this->client->request('GET', $this->path('').$suffix);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, $suffix);
        }

        $this->client->request('GET', '/konto/profil');
        $this->press($page, self::NEXT, ['mainKind' => 'castle']);
        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        self::assertSame('{}', $this->answers());
    }

    public function test_the_last_screen_sent_twice_leaves_one_location(): void
    {
        $this->logInAsManager();
        $page = $this->pressTo('gaeste', $this->screen('adresse'), ['name' => self::NAME, 'town' => self::TOWN]);

        $this->press($page, self::NEXT, self::GUESTS);
        $this->press($page, self::NEXT, self::GUESTS);

        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        self::assertSame(1, $this->rows('venues'));
    }

    public function test_a_published_name_shows_the_match_until_it_is_confirmed(): void
    {
        $this->logInAsManager();
        $venue = DetailVenues::minimal('seehaus-meilen', self::NAME);

        $page = $this->press($this->screen('adresse'), self::NEXT, ['name' => self::NAME, 'town' => self::TOWN]);

        self::assertResponseStatusCodeSame(Response::HTTP_OK);
        self::assertSame('{}', $this->answers());
        $ask = $page->filter('#new-location-matches form');
        self::assertSame('/konto/locations/zugriff', $ask->attr('action'));
        self::assertSame((string) $venue->number(), $ask->filter('input[name="number"]')->attr('value'));
        self::assertSame(self::NAME, $ask->filter('input[name="q"]')->attr('value'));
        self::assertSame('Zugriff anfragen', $ask->filter('button')->text());

        $page = $this->pressTo('gaeste', $page, button: 'Trotzdem neu anlegen');
        $page = $this->client->click($page->selectLink('Zurück')->link());
        self::assertSame(self::NAME, $page->filter('input[name="entry[name]"]')->attr('value'));

        $this->press($this->screen('gaeste'), self::NEXT, self::GUESTS);
        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(2, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venues WHERE name = ?', [self::NAME]));
    }

    public function test_only_published_locations_match(): void
    {
        $this->logInAsManager();
        VenueFactory::createOne(['name' => self::NAME, 'status' => VenueStatus::Unpublished]);

        $page = $this->pressTo('gaeste', $this->screen('adresse'), ['name' => self::NAME, 'town' => self::TOWN]);
        $this->press($page, self::NEXT, self::GUESTS);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(2, $this->rows('venues'));
    }

    public function test_an_ambiguous_town_asks_for_the_canton(): void
    {
        $this->logInAsManager();
        $this->connection->executeStatement("INSERT INTO towns (id, canton_code, zip, name, slug, bfs_number, lat, lng, population) VALUES ('019a0000-0000-7000-8000-00000000a001', 'sz', '8706', 'Meilen', 'meilen-sz', 99001, 47.1, 8.7, 10)");
        $this->connection->executeStatement("INSERT INTO town_zips (zip, town_id) VALUES ('8706', '019a0000-0000-7000-8000-00000000a001')");
        $page = $this->screen('adresse');
        self::assertCount(0, $page->filter('[name="entry[canton]"]'));

        $page = $this->press($page, self::NEXT, ['name' => self::NAME, 'town' => self::TOWN]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Bitte den Kanton wählen', $page->filter('#entry-form')->text());

        $page = $this->pressTo('gaeste', $page, ['canton' => 'sz']);
        $this->press($page, self::NEXT, self::GUESTS);
        self::assertSame('sz', $this->connection->fetchOne('SELECT canton_code FROM venues WHERE name = ?', [self::NAME]));
    }

    /**
     * Enter presses a form's first submit button in the document, wherever that stands.
     */
    public function test_enter_means_weiter(): void
    {
        $this->logInAsManager();

        foreach (['art', 'lage', 'adresse', 'gaeste'] as $screen) {
            $buttons = $this->screen($screen)->filter('button[type="submit"][form="entry-form"], #entry-form button[type="submit"]');

            self::assertSame([null, 'beenden', null], $buttons->each(static fn (Crawler $button): ?string => $button->attr('name')), $screen);
        }
    }

    public function test_a_bad_token_starts_nothing(): void
    {
        $this->logInAsManager();

        $this->client->request('POST', self::START, ['_token' => 'wrong']);

        self::assertResponseRedirects(self::START, Response::HTTP_SEE_OTHER);
        self::assertSame(0, $this->rows('portal_entry_drafts'));
    }

    /**
     * From the chapter's page to the first screen.
     */
    private function start(): Crawler
    {
        $this->press($this->client->request('GET', self::START), self::NEXT);
        self::assertResponseRedirects($this->path('art'), Response::HTTP_SEE_OTHER);

        return $this->client->followRedirect();
    }

    /**
     * A screen of the only draft, which is started when there is none.
     */
    private function screen(string $screen): Crawler
    {
        if (0 === $this->rows('portal_entry_drafts')) {
            $this->start();
        }
        $page = $this->client->request('GET', $this->path($screen));
        self::assertResponseIsSuccessful();

        return $page;
    }

    /**
     * @param array<string, string> $fields
     */
    private function press(Crawler $page, string $button, array $fields = []): Crawler
    {
        $values = [];
        foreach ($fields as $field => $value) {
            $values['entry['.$field.']'] = $value;
        }

        return $this->client->submit($page->selectButton($button)->form(), $values);
    }

    /**
     * @param array<string, string> $fields
     */
    private function pressTo(string $next, Crawler $page, array $fields = [], string $button = self::NEXT): Crawler
    {
        $this->press($page, $button, $fields);
        self::assertResponseRedirects($this->path($next), Response::HTTP_SEE_OTHER);

        return $this->client->followRedirect();
    }

    private function path(string $screen): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM portal_entry_drafts');
        self::assertIsString($id);

        return rtrim(self::START.'/'.$id.'/'.$screen, '/');
    }

    private function answers(): string
    {
        return (string) $this->connection->fetchOne('SELECT answers FROM portal_entry_drafts');
    }

    private function unfinished(PortalUser $manager, int $count): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $venue = VenueFactory::createOne(['status' => VenueStatus::Unpublished]);
            SubmissionFactory::createOne(['venue' => $venue]);
            PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);
        }
    }

    private function rows(string $table): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM '.$table);
    }
}
