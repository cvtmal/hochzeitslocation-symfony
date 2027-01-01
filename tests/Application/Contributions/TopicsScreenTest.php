<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Admin\ValueObject\AdminRole;
use App\Contributions\Command\TakeOverGuide;
use App\Contributions\Entity\Invitation;
use App\Contributions\Entity\Topic;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\TopicState;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\TopicFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Messenger\MessageBusInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * /admin/themen (#99, R-103 to R-105, #92): the form with its questions, the invitations and the guide of a topic, the
 * state by hand, the deletion and the invitation from a topic. `OverviewsTest` has the list.
 */
final class TopicsScreenTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private const string URL = '/admin/themen';

    public function test_an_anonymous_visitor_is_sent_to_the_login(): void
    {
        foreach (['GET' => self::URL.'/neu', 'POST' => self::URL.'/'.EntityId::generate().'/loeschen'] as $method => $url) {
            $this->client->request($method, $url);
            self::assertResponseRedirects('/admin/login');
        }
    }

    public function test_create_needs_no_search_term_and_no_question(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->submitNew([]);

        self::assertResponseStatusCodeSame(303);
        $crawler = $this->client->followRedirect();
        self::assertSame('Thema erstellt.', $crawler->filter('.toast')->text());
        self::assertSelectorTextSame('h1', 'Kutsche');
        self::assertSame(['offen'], array_map(mb_strtolower(...), $crawler->filter('.record-header .pill')->each(static fn (Crawler $pill): string => $pill->text())));
        self::assertSame(['Kutsche', null, 0, '[]'], $this->connection->fetchNumeric("SELECT topic, search_term, searches_per_month, questions::text FROM contribution_topics WHERE topic = 'Kutsche'"));
    }

    /**
     * @return iterable<string, array{array<string, string>, string}>
     */
    public static function refused_input(): iterable
    {
        yield 'blank topic' => [['topic' => ' '], 'Bitte ein Thema eingeben.'];
        yield 'blank profession' => [['wantedProfession' => ''], 'Bitte einen Beruf eingeben.'];
        yield 'blank working title' => [['workingTitle' => ''], 'Bitte einen Arbeitstitel eingeben.'];
        foreach (['no number' => '', 'negative' => '-1', 'text' => 'abc', 'too many' => '1000001'] as $name => $searches) {
            yield 'searches: '.$name => [['searchesPerMonth' => $searches], "Bitte eine ganze Zahl zwischen 0 und 1'000'000 eingeben."];
        }
        yield 'long question' => [['questions][2' => str_repeat('a', 201)], 'Bitte höchstens 200 Zeichen eingeben.'];
        yield 'NUL in a question' => [['questions][0' => "a\0b"], ''];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('refused_input')]
    public function test_refused_input_stores_nothing(array $input, string $message): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->submitNew($input);

        self::assertResponseStatusCodeSame(422);
        $field = $crawler->filter('[name="topic['.array_key_first($input).']"]');
        self::assertSame('true', $field->attr('aria-invalid'));
        self::assertStringContainsString($message, $crawler->filter('form[name="topic"]')->text());
        self::assertSame(43, $this->connection->fetchOne('SELECT COUNT(*) FROM contribution_topics'));
    }

    public function test_questions_are_added_changed_and_removed_by_saving(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = TopicFactory::createOne(['questions' => array_map(static fn (int $n): string => 'Frage '.$n.'?', range(1, 8))])->id();

        $this->save($id, ['questions][0' => '', 'questions][1' => 'Geändert?', 'questions][8' => 'Neu?']);

        self::assertResponseRedirects(self::URL.'/'.$id);
        self::assertSame(['Geändert?', 'Frage 3?', 'Frage 4?', 'Frage 5?', 'Frage 6?', 'Frage 7?', 'Frage 8?', 'Neu?'], $this->questions($id));
        self::assertCount(11, $this->client->followRedirect()->filter('input[name^="topic[questions]"]'));
    }

    public function test_a_move_saves_the_whole_form_and_returns_to_the_questions(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = TopicFactory::createOne(['questions' => ['A?', 'B?', 'C?']])->id();

        $this->save($id, ['workingTitle' => 'Neuer Titel'], 'down-0');

        self::assertResponseRedirects(self::URL.'/'.$id.'#topic-questions');
        self::assertSame(['B?', 'A?', 'C?'], $this->questions($id));
        self::assertSame('Neuer Titel', $this->connection->fetchOne('SELECT working_title FROM contribution_topics WHERE id = ?', [$id]));

        $this->save($id, [], 'up-2');
        self::assertSame(['B?', 'C?', 'A?'], $this->questions($id));
        $this->save($id, [], 'remove-1');
        self::assertSame(['B?', 'A?'], $this->questions($id));
    }

    public function test_enter_saves_and_the_outer_arrows_do_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = TopicFactory::createOne(['questions' => ['A?', 'B?']])->id();

        $form = $this->client->request('GET', self::URL.'/'.$id)->filter('form[name="topic"]');

        self::assertNull($form->filter('button[type="submit"]')->first()->attr('name'), 'Enter presses the first submit button.');
        self::assertSame(
            ['down-0', 'remove-0', 'up-1', 'remove-1'],
            $form->filter('button[name="move"]')->each(static fn (Crawler $button): string => (string) $button->attr('value')),
        );
        self::assertCount(2, $form->filter('button[type="button"][aria-disabled="true"]'));
    }

    public function test_the_state_is_set_by_hand_in_both_directions(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = TopicFactory::createOne()->id();

        foreach (['published', 'open'] as $state) {
            $this->client->submit($this->stateForm($id), ['topic_state[state]' => $state]);
            self::assertResponseRedirects(self::URL.'/'.$id);
            self::assertSame($state, $this->state($id));
        }

        $form = $this->stateForm($id);
        $this->client->request('POST', $form->getUri(), array_replace_recursive($form->getPhpValues(), ['topic_state' => ['state' => 'erfunden']]));
        self::assertResponseRedirects(self::URL.'/'.$id);
        self::assertSame('open', $this->state($id));
        self::assertCount(1, $this->client->followRedirect()->filter('.toast'));
    }

    public function test_the_guide_decides_the_stage_and_hides_the_state_form(): void
    {
        $this->logInAs(AdminRole::Editor);
        $topic = TopicFactory::new()->inState(TopicState::Submitted)->create();
        $invitation = $this->sentInvitation($topic, 'Anna Muster');
        $url = self::URL.'/'.$topic->id();
        $crawler = $this->client->request('GET', $url);
        self::assertCount(1, $crawler->filter('form[name="topic_state"]'));
        self::assertSame('/admin/einladungen/'.$invitation->id().'#submission-card', $crawler->filter('.record-header')->selectLink('Antworten ansehen')->attr('href'));

        $guide = $this->takeOver($invitation);

        $crawler = $this->client->request('GET', $url);
        self::assertCount(0, $crawler->filter('form[name="topic_state"]'));
        self::assertSame(['Entwurf'], self::pills($crawler->filter('.record-header')));
        self::assertSame('/admin/ratgeber/'.$guide, $crawler->filter('.record-header')->selectLink('Text bearbeiten')->attr('href'));
        self::assertStringContainsString('noch nicht online', $crawler->filter('[aria-labelledby="topic-guide"]')->text());

        $this->connection->executeStatement("UPDATE guides SET published_on = (now() AT TIME ZONE 'Europe/Zurich')::date");

        $crawler = $this->client->request('GET', $url);
        self::assertSame(['Online'], self::pills($crawler->filter('.record-header')));
        $slug = $this->connection->fetchOne('SELECT slug FROM guides');
        self::assertIsString($slug);
        foreach (['.record-header', '[aria-labelledby="topic-guide"]'] as $place) {
            self::assertSame('/ratgeber/'.$slug, $crawler->filter($place)->selectLink('Ansehen')->attr('href'), $place);
        }
        self::assertSame('/admin/ratgeber/'.$guide, $crawler->filter('[aria-labelledby="topic-guide"]')->selectLink('Text bearbeiten')->attr('href'));
    }

    public function test_the_page_shows_every_invitation_with_its_next_step(): void
    {
        $this->logInAs(AdminRole::Editor);
        $topic = TopicFactory::new()->inState(TopicState::Submitted)->create();
        $drafted = $this->sentInvitation($topic, 'Anna Muster');
        $guide = $this->takeOver($drafted);
        $sent = $this->sentInvitation($topic, 'Beat Beispiel');
        $open = InvitationFactory::createOne(['kind' => InvitationKind::Guide, 'topic' => $topic, 'name' => 'Carla Muster']);
        $locked = InvitationFactory::new()->locked()->create(['kind' => InvitationKind::Guide, 'topic' => $topic, 'name' => 'Dario Beispiel']);
        InvitationFactory::createOne(['kind' => InvitationKind::Guide, 'topic' => TopicFactory::createOne(), 'name' => 'Anderes Thema']);

        $crawler = $this->client->request('GET', self::URL.'/'.$topic->id());

        $rows = [];
        foreach ($crawler->filter('#invitation-list tbody tr') as $node) {
            $row = new Crawler($node, 'http://localhost/');
            $step = $row->filter('td')->last()->filter('a, button');
            $rows[$row->filter('a')->first()->text()] = [self::pills($row), $step->text(), $step->attr('href') ?? $step->attr('data-copy-text')];
        }
        ksort($rows);
        self::assertSame([
            'Anna Muster' => [['Entwurf'], 'Text bearbeiten', '/admin/ratgeber/'.$guide],
            'Beat Beispiel' => [['Eingereicht'], 'Antworten ansehen', '/admin/einladungen/'.$sent->id().'#submission-card'],
            'Carla Muster' => [['Angefragt'], 'Link kopieren', 'http://localhost/einladung/'.$open->token()],
            'Dario Beispiel' => [['Angefragt', 'Gesperrt'], 'Einladung öffnen', '/admin/einladungen/'.$locked->id()],
        ], $rows);
        self::assertSame(1, $crawler->filter('[data-copy-status]')->count());
    }

    public function test_only_a_topic_without_invitations_is_deleted(): void
    {
        $this->logInAs(AdminRole::Editor);
        $topic = TopicFactory::createOne();
        $invitation = InvitationFactory::createOne(['kind' => InvitationKind::Guide, 'topic' => $topic]);
        $url = self::URL.'/'.$topic->id();

        $this->client->request('POST', $url.'/loeschen', ['_token' => 'falsch']);
        self::assertResponseRedirects($url);

        $this->client->submit($this->deleteForm($url));
        self::assertResponseRedirects($url);
        self::assertStringContainsString('Zu diesem Thema gibt es Einladungen', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame('open', $this->state($topic->id()));

        $this->connection->executeStatement('DELETE FROM contribution_invitations WHERE id = ?', [$invitation->id()]);
        $this->client->submit($this->deleteForm($url));
        self::assertResponseRedirects('/admin/ratgeber');
        self::assertFalse($this->state($topic->id()));
    }

    public function test_an_invitation_from_a_topic_shows_it_and_moves_its_state(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = TopicFactory::createOne(['topic' => 'Kutsche'])->id();
        $url = self::URL.'/'.$id.'/einladung';

        $form = $this->client->request('GET', $url)->filter('form[name="invitation"]');
        self::assertStringContainsString('Hochzeitstipp: Kutsche', $form->text());
        self::assertSame(
            ['invitation[name]', 'invitation[email]', 'invitation[note]'],
            $form->filter('input:not([type="hidden"]), select, textarea')->each(static fn (Crawler $field): string => (string) $field->attr('name')),
        );
        $this->client->submit($form->form(), ['invitation[name]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame('open', $this->state($id));

        foreach (['Gina Muster', 'Hans Muster'] as $name) {
            $this->client->submit($this->client->request('GET', $url)->filter('form[name="invitation"]')->form(), ['invitation[name]' => $name]);
            self::assertResponseStatusCodeSame(303);
        }
        self::assertSame(2, $this->connection->fetchOne("SELECT COUNT(*) FROM contribution_invitations WHERE topic_id = ? AND kind = 'guide'", [$id]));
        self::assertSame(TopicState::Requested->value, $this->state($id));

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextSame('.record-header__subtitle', 'Hochzeitstipp · Kutsche');
        self::assertSame(['CMS', 'Hochzeitstipps', 'Kutsche', 'Hans Muster'], $crawler->filter('.breadcrumbs__item')->each(static fn (Crawler $item): string => $item->text()));
        self::assertSame('Hochzeitstipps', $crawler->filter('.sidebar__item--active')->text());
        $labels = $crawler->filter('.property__label')->each(static fn (Crawler $label): string => $label->text());
        self::assertContains('Thema', $labels);
        self::assertNotContains('Location', $labels);
        self::assertCount(1, $crawler->filter('.property__value a[href="'.self::URL.'/'.$id.'"]'));
        $delete = $crawler->filter('form[action$="/loeschen"]')->form();
        $crawler = $this->client->request('GET', self::URL.'/'.$id);
        self::assertSame('Hochzeitstipps', $crawler->filter('.sidebar__item--active')->text());
        self::assertCount(2, $crawler->filter('#invitation-list tbody tr'));

        $this->client->submit($delete);
        self::assertResponseRedirects(self::URL.'/'.$id);
    }

    public function test_an_unknown_topic_is_not_found(): void
    {
        $this->logInAs(AdminRole::Editor);

        foreach (['', '/einladung'] as $path) {
            $this->client->request('GET', self::URL.'/'.EntityId::generate().$path);
            self::assertResponseStatusCodeSame(404);
        }
    }

    /**
     * @param array<string, string> $input
     */
    private function submitNew(array $input): Crawler
    {
        $form = $this->client->request('GET', self::URL.'/neu')->filter('form[name="topic"]')->form();

        return $this->client->submit($form, self::fields($input + ['topic' => 'Kutsche', 'searchesPerMonth' => '0', 'wantedProfession' => 'Kutscherin', 'workingTitle' => 'Die Kutsche']));
    }

    /**
     * @param array<string, string> $input
     */
    private function save(string $id, array $input, ?string $move = null): void
    {
        $form = $this->client->request('GET', self::URL.'/'.$id)->filter('form[name="topic"]');
        $this->client->submit(null === $move ? $form->form() : $form->filter('button[value="'.$move.'"]')->form(), self::fields($input));
    }

    /**
     * @param array<string, string> $input
     *
     * @return array<string, string>
     */
    private static function fields(array $input): array
    {
        return array_combine(array_map(static fn (string $field): string => 'topic['.$field.']', array_keys($input)), $input);
    }

    private function sentInvitation(Topic $topic, string $name): Invitation
    {
        $invitation = InvitationFactory::new()->submitted()->create(['kind' => InvitationKind::Guide, 'topic' => $topic, 'name' => $name]);
        QuestionnaireSubmissionFactory::new()
            ->answers(['full_name' => $name, 'profession' => 'dj_music', 'portrait' => 'Ich lege auf.'], 4)
            ->submitted()
            ->create(['invitation' => $invitation]);

        return $invitation;
    }

    private function takeOver(Invitation $invitation): string
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $bus->dispatch(new TakeOverGuide($invitation->id()));
        $guide = $this->connection->fetchOne('SELECT guide_id FROM contribution_submissions WHERE invitation_id = ?', [$invitation->id()]);
        self::assertIsString($guide);

        return $guide;
    }

    /**
     * @return list<string>
     */
    private static function pills(Crawler $part): array
    {
        return $part->filter('.pill')->each(static fn (Crawler $pill): string => $pill->text());
    }

    private function stateForm(string $id): \Symfony\Component\DomCrawler\Form
    {
        return $this->client->request('GET', self::URL.'/'.$id)->filter('form[name="topic_state"]')->form();
    }

    private function deleteForm(string $url): \Symfony\Component\DomCrawler\Form
    {
        return $this->client->request('GET', $url)->filter('form[action="'.$url.'/loeschen"]')->form();
    }

    private function state(string $id): mixed
    {
        return $this->connection->fetchOne('SELECT state FROM contribution_topics WHERE id = ?', [$id]);
    }

    /**
     * @return list<string>
     */
    private function questions(string $id): array
    {
        return json_decode((string) $this->connection->fetchOne('SELECT questions FROM contribution_topics WHERE id = ?', [$id]), true, flags: \JSON_THROW_ON_ERROR);
    }
}
