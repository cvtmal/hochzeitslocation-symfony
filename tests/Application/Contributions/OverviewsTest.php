<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Admin\ValueObject\AdminRole;
use App\Contributions\Command\TakeOverExpertReport;
use App\Contributions\Command\TakeOverGuide;
use App\Contributions\ValueObject\InvitationKind;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\TopicFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The one list of the Hochzeitstipps and the one of the Location-Empfehlungen (#92), and the way back from the editors.
 */
final class OverviewsTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private const string GUIDES = '/admin/ratgeber';
    private const string REPORTS = '/admin/profi-empfehlungen';

    public function test_an_anonymous_visitor_is_sent_to_the_login(): void
    {
        foreach ([self::GUIDES, self::REPORTS] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/admin/login', message: $url);
        }
    }

    public function test_the_topics_stand_by_searches_and_start_with_an_invitation(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', self::GUIDES);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Hochzeitstipps 43');
        self::assertSame('Hochzeitstipps', $crawler->filter('.sidebar__item--active')->text());
        $names = $crawler->filter('#guide-list tbody tr td:first-child a')->each(static fn (Crawler $link): string => $link->text());
        self::assertCount(43, $names);
        self::assertSame(['Hochzeitstorte', 'Trauungsarten im Vergleich'], [$names[0], $names[42]]);
        foreach (['/admin/ratgeber/autoren', '/admin/ratgeber/bilder', '/admin/ratgeber/neu', '/admin/themen/neu'] as $url) {
            self::assertCount(1, $crawler->filter('a.btn[href="'.$url.'"]'), $url);
        }
        self::assertCount(1, $crawler->filter('[data-copy-status]'));

        $this->client->click($crawler->filter('#guide-list tbody tr')->first()->selectLink('Einladung erstellen')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Einladung erstellen');
        self::assertSame('Hochzeitstipps', $this->client->getCrawler()->filter('.sidebar__item--active')->text());
    }

    /**
     * The whole way with the offered step only: link, answers, draft, page.
     */
    public function test_each_step_of_a_hochzeitstipp_leads_to_the_next(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = TopicFactory::createOne(['topic' => 'Kutsche'])->id();
        $this->client->click($this->row('/admin/themen/'.$id)->selectLink('Einladung erstellen')->link());
        $this->client->submitForm('Einladung erstellen', ['invitation[name]' => 'Anna Muster']);
        self::assertResponseStatusCodeSame(303);
        [$invitation, $token] = $this->connection->fetchNumeric('SELECT id, token FROM contribution_invitations WHERE topic_id = ?', [$id]) ?: [null, null];
        self::assertIsString($invitation);

        $row = $this->row('/admin/themen/'.$id);
        self::assertSame('Angefragt', $row->filter('.pill')->text());
        $copy = $row->filter('button[data-copy-text]');
        self::assertSame(['http://localhost/einladung/'.$token, 'Link kopieren: Kutsche'], [$copy->attr('data-copy-text'), $copy->attr('aria-label')]);

        // The person sends the questionnaire.
        $this->connection->executeStatement("UPDATE contribution_invitations SET state = 'submitted' WHERE id = ?", [$invitation]);
        $this->connection->executeStatement("UPDATE contribution_topics SET state = 'submitted' WHERE id = ?", [$id]);
        $this->connection->executeStatement(
            "INSERT INTO contribution_submissions (id, invitation_id, answers, current_step, submitted_at) VALUES (?, ?, '{\"full_name\": \"Anna Muster\", \"portrait\": \"Ich fahre Kutsche.\", \"profession\": \"other\"}', 4, now())",
            [EntityId::generate(), $invitation],
        );

        $row = $this->row('/admin/themen/'.$id);
        self::assertSame('Eingereicht', $row->filter('.pill')->text());
        $crawler = $this->client->click($row->selectLink('Antworten ansehen')->link());
        self::assertSame('#takeover-card', $crawler->filter('.record-header')->selectLink('Als Entwurf übernehmen')->attr('href'));
        self::assertSelectorExists('#takeover-card');
        self::assertSelectorExists('#submission-card');
        $this->client->submit($crawler->selectButton('Als Entwurf übernehmen')->form());
        $crawler = $this->client->followRedirect();

        $crawler = $this->client->click($crawler->filter('.record-header')->selectLink('Text bearbeiten')->link());
        self::assertResponseIsSuccessful();
        self::assertSame('Hochzeitstipps', $crawler->filter('.sidebar__item--active')->text());
        $origin = $crawler->filter('aside [aria-labelledby="post-origin"]');
        self::assertSame('/admin/themen/'.$id, $origin->selectLink('Kutsche')->attr('href'));
        self::assertSame('/admin/einladungen/'.$invitation.'#submission-card', $origin->selectLink('Antworten ansehen')->attr('href'));
        $row = $this->row('/admin/themen/'.$id);
        self::assertSame(['Entwurf', 'Text bearbeiten'], [$row->filter('.pill')->text(), $row->filter('td')->last()->text()]);

        $crawler = $this->client->click($row->selectLink('Text bearbeiten')->link());
        $this->client->submit($crawler->filter('form#guide-form')->form(), ['guide[publishedOn]' => '2026-01-15', 'guide[title]' => 'Kutsche', 'guide[metaDescription]' => 'Alles zur Kutsche.', 'guide[intro]' => 'Mit Pferd.']);
        self::assertResponseStatusCodeSame(303);
        $row = $this->row('/admin/themen/'.$id);
        self::assertSame('Online 15.01.2026', $row->filter('td')->eq(3)->text());
        $this->client->click($row->selectLink('Ansehen')->link());
        self::assertResponseIsSuccessful();
        self::assertStringStartsWith('/ratgeber/', $this->client->getRequest()->getPathInfo());
    }

    public function test_the_empty_list_of_location_empfehlungen_leads_to_the_form(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', self::REPORTS);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.empty__title', 'Noch keine Location-Empfehlungen');
        self::assertSame('Location-Empfehlungen', $crawler->filter('.sidebar__item--active')->text());
        self::assertCount(1, $crawler->filter('a.btn[href="/admin/profi-empfehlungen/neu"]'));
        $crawler = $this->client->click($crawler->selectLink('Einladung erstellen')->link());
        self::assertSelectorTextSame('h1', 'Einladung erstellen');
        self::assertSame('Location-Empfehlungen', $crawler->filter('.sidebar__item--active')->text());
    }

    public function test_the_list_shows_stage_last_activity_and_next_step(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = VenueFactory::createOne(['name' => 'Schloss Laufen']);
        $open = InvitationFactory::createOne(['name' => 'Anna Muster', 'venue' => $venue]);
        $locked = InvitationFactory::new()->locked()->create(['name' => 'Elena Muster']);
        InvitationFactory::new()->expired()->create(['name' => 'Fabio Beispiel']);
        InvitationFactory::createOne(['name' => 'Gina Muster', 'kind' => InvitationKind::Guide, 'topic' => TopicFactory::createOne()]);
        $this->client->request('GET', '/einladung/'.$open->token());
        self::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', self::REPORTS);

        self::assertSelectorTextSame('h1', 'Location-Empfehlungen 3');
        $anna = $this->named($crawler, 'Anna Muster');
        self::assertSame(['Schloss Laufen', 'Angefragt'], [$anna->filter('td')->eq(1)->text(), $anna->filter('td')->eq(2)->text()]);
        self::assertMatchesRegularExpression('/\d{4}, \d{2}:\d{2}$/', $anna->filter('td')->eq(3)->text());
        self::assertSame('http://localhost/einladung/'.$open->token(), $anna->filter('button[hidden]')->attr('data-copy-text'));
        $elena = $this->named($crawler, 'Elena Muster');
        self::assertSame('Angefragt Gesperrt', $elena->filter('td')->eq(2)->text());
        self::assertSame('/admin/einladungen/'.$locked->id(), $elena->selectLink('Einladung öffnen')->attr('href'));
        self::assertSame('Angefragt Abgelaufen', $this->named($crawler, 'Fabio Beispiel')->filter('td')->eq(2)->text());
    }

    public function test_a_report_made_from_answers_leads_back_to_them(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = VenueFactory::createOne(['name' => 'Schloss Laufen']);
        $invitation = InvitationFactory::new()->submitted()->create(['name' => 'Anna Muster']);
        QuestionnaireSubmissionFactory::new()
            ->answers(['full_name' => 'Anna Muster', 'profession' => 'dj_music', 'portrait' => 'Ich lege auf.', 'location' => ['text' => 'Schloss Laufen', 'venue' => $venue->id()]], 7)
            ->submitted()
            ->create(['invitation' => $invitation]);
        $this->bus()->dispatch(new TakeOverExpertReport($invitation->id()));

        $row = $this->named($this->client->request('GET', self::REPORTS), 'Anna Muster');
        self::assertSame('Entwurf', $row->filter('.pill')->text());
        $crawler = $this->client->click($row->selectLink('Text bearbeiten')->link());

        self::assertResponseIsSuccessful();
        self::assertSame('Location-Empfehlungen', $crawler->filter('.sidebar__item--active')->text());
        $origin = $crawler->filter('aside [aria-labelledby="post-origin"]');
        self::assertSame('/admin/einladungen/'.$invitation->id().'#submission-card', $origin->selectLink('Antworten ansehen')->attr('href'));
        self::assertStringNotContainsString('Thema', $origin->text());
    }

    public function test_a_guide_nobody_was_invited_for_has_no_origin(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::new()->submitted()->create(['kind' => InvitationKind::Guide, 'topic' => TopicFactory::createOne()]);
        QuestionnaireSubmissionFactory::new()->answers(['full_name' => 'Anna Muster', 'portrait' => 'Ich lege auf.'], 4)->submitted()->create(['invitation' => $invitation]);
        $this->bus()->dispatch(new TakeOverGuide($invitation->id()));
        $guide = $this->connection->fetchOne('SELECT id FROM guides');
        self::assertIsString($guide);
        $this->client->request('GET', self::GUIDES.'/'.$guide);
        self::assertSelectorExists('#post-origin');

        $this->connection->executeStatement('DELETE FROM contribution_invitations');

        $this->client->request('GET', self::GUIDES.'/'.$guide);
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('aside');
        self::assertSame('Text bearbeiten', $this->row(self::GUIDES.'/'.$guide)->filter('td')->last()->text());
    }

    private function row(string $url): Crawler
    {
        return $this->client->request('GET', self::GUIDES)->filter('#guide-list tbody tr')
            ->reduce(static fn (Crawler $row): bool => $row->filter('a')->first()->attr('href') === $url);
    }

    private function named(Crawler $list, string $name): Crawler
    {
        return $list->filter('#expert-report-list tbody tr')->reduce(static fn (Crawler $row): bool => $row->filter('a')->first()->text() === $name);
    }

    private function bus(): MessageBusInterface
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus;
    }
}
