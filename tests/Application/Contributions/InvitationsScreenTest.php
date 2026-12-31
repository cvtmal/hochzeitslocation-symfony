<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Admin\ValueObject\AdminRole;
use App\Contributions\Entity\Invitation;
use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\ValueObject\InvitationKind;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\TestImages;
use App\Venues\Entity\Venue;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * /admin/einladungen (#95, R-87, R-89, R-90, R-99): the list, the form, the screen and its actions.
 */
final class InvitationsScreenTest extends WebTestCase
{
    use AdminSession;
    use Factories;

    private const string URL = '/admin/einladungen';

    public function test_an_anonymous_visitor_is_sent_to_the_login(): void
    {
        $this->client->request('GET', self::URL);
        self::assertResponseRedirects('/admin/login');
        $this->client->request('POST', self::URL.'/'.EntityId::generate().'/loeschen');
        self::assertResponseRedirects('/admin/login');
    }

    public function test_the_empty_list_leads_to_the_form(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', self::URL);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('.empty__title', 'Noch keine Einladungen');
        self::assertSame('Einladungen', $crawler->filter('.sidebar__item--active')->text());
        $this->client->click($crawler->selectLink('Einladung erstellen')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Einladung erstellen');
    }

    public function test_only_the_name_is_required(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->submitNew(['name' => '  Anna Muster  ']);

        self::assertResponseStatusCodeSame(303);
        $crawler = $this->client->followRedirect();
        self::assertSame('Einladung für Anna Muster erstellt.', $crawler->filter('.toast')->text());
        self::assertSelectorTextSame('h1', 'Anna Muster');
        self::assertSame(['Anna Muster', null, null, null, null], $this->connection->fetchNumeric('SELECT name, email, profession, venue_id, note FROM contribution_invitations'));
        self::assertSame(0, $crawler->selectButton('Einladung per E-Mail senden')->count());
    }

    public function test_a_full_invitation_shows_its_link_and_is_announced_once(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue('Schloss Laufen');
        $published = [];
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(InvitationStateChanged::class, static function (InvitationStateChanged $event) use (&$published): void {
            $published[] = [$event->invitationId, $event->state];
        });

        $this->submitNew(['name' => 'Anna Muster', 'email' => 'anna@example.ch', 'profession' => 'dj_music', 'venue' => $venue->id(), 'note' => "Erste Zeile\n<b>Zweite</b>"]);

        self::assertResponseStatusCodeSame(303);
        [$id, $token] = $this->connection->fetchNumeric('SELECT id, token FROM contribution_invitations') ?: [null, null];
        self::assertResponseRedirects(self::URL.'/'.$id);
        self::assertSame([[$id, InvitationState::Open]], $published);
        $crawler = $this->client->followRedirect();
        $link = 'http://localhost/einladung/'.$token;
        self::assertSame($link, self::property($crawler, 'Persönlicher Link')->text());
        self::assertSame($link, $crawler->filter('button[data-copy-text][hidden]')->attr('data-copy-text'));
        self::assertSame('anna@example.ch', self::property($crawler, 'E-Mail')->text());
        self::assertSame('DJ und Musik', self::property($crawler, 'Tätigkeit')->text());
        self::assertSame('Schloss Laufen', self::property($crawler, 'Location')->text());
        self::assertSame("Erste Zeile<br>\n&lt;b&gt;Zweite&lt;/b&gt;", self::property($crawler, 'Interne Notiz')->html());
        self::assertSame(['offen'], self::pills($crawler->filter('.record-header')));
    }

    /**
     * @return iterable<string, array{array<string, string>, string, string}>
     */
    public static function refusedInput(): iterable
    {
        yield 'no name' => [['name' => ' '], 'name', 'Bitte einen Namen eingeben.'];
        yield 'a name of 121 characters' => [['name' => str_repeat('x', 121)], 'name', 'Bitte höchstens 120 Zeichen eingeben.'];
        yield 'a bad e-mail' => [['email' => 'anna'], 'email', 'Bitte eine gültige E-Mail-Adresse eingeben.'];
        yield 'an e-mail with invalid UTF-8' => [['email' => "anna\xff@example.ch"], 'email', 'Der Text enthält ungültige Zeichen.'];
        yield 'an unknown venue' => [['venue' => '01a2cc31-0ce0-7244-87e6-488c19a95b2a'], 'venue', 'Bitte eine Location aus der Liste wählen.'];
        yield 'a venue that is no id' => [['venue' => 'Schloss'], 'venue', 'Bitte eine Location aus der Liste wählen.'];
        yield 'a note with a NUL' => [['note' => "a\0b"], 'note', 'Der Text enthält ungültige Zeichen.'];
        yield 'a note of 2001 characters' => [['note' => str_repeat('x', 2001)], 'note', 'Bitte höchstens 2000 Zeichen eingeben.'];
    }

    /**
     * @param array<string, string> $input
     */
    #[DataProvider('refusedInput')]
    public function test_invalid_input_is_a_422_on_its_field(array $input, string $field, string $message): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->submitNew($input + ['name' => 'Anna Muster']);

        self::assertResponseStatusCodeSame(422);
        $errors = $crawler->filter('.field__error');
        self::assertSame(1, $errors->count());
        self::assertStringContainsString($message, $errors->text());
        self::assertStringContainsString((string) $errors->attr('id'), (string) $crawler->filter('[name="invitation['.$field.']"]')->attr('aria-describedby'));
        self::assertSame(0, $this->invitationCount());
    }

    public function test_the_chosen_venue_keeps_its_name_after_a_422(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->submitNew(['name' => '', 'venue' => self::venue('Schloss Laufen')->id()]);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Schloss Laufen', (string) $this->client->getResponse()->getContent());
    }

    public function test_the_list_shows_piece_state_and_last_activity_with_the_actions(): void
    {
        $this->logInAs(AdminRole::Editor);
        $open = InvitationFactory::createOne(['name' => 'Anna Muster', 'venue' => self::venue('Schloss Laufen')]);
        InvitationFactory::new()->locked()->create(['name' => 'Elena Muster']);
        InvitationFactory::new()->expired()->create(['name' => 'Fabio Beispiel']);

        $crawler = $this->client->request('GET', self::URL);

        self::assertSelectorTextSame('h1', 'Einladungen 3');
        $row = self::row($crawler, 'Anna Muster');
        self::assertSame('Location-Empfehlung Schloss Laufen', $row->filter('td')->eq(1)->text());
        self::assertSame(['offen'], self::pills($row));
        self::assertSame('–', $row->filter('td')->eq(3)->text());
        self::assertSame('http://localhost/einladung/'.$open->token(), $row->filter('[aria-label="Link kopieren: Anna Muster"]')->attr('data-copy-text'));
        self::assertSame('invitation-lock-'.$open->id(), $row->filter('[aria-label="Sperren: Anna Muster"]')->attr('commandfor'));
        self::assertSame('invitation-delete-'.$open->id(), $row->filter('[aria-label="Löschen: Anna Muster"]')->attr('commandfor'));
        self::assertSame(['offen', 'Gesperrt'], self::pills(self::row($crawler, 'Elena Muster')));
        self::assertSame(0, self::row($crawler, 'Elena Muster')->filter('[aria-label^="Sperren"]')->count());
        self::assertSame(['offen', 'Abgelaufen'], self::pills(self::row($crawler, 'Fabio Beispiel')));
        self::assertSame(1, $crawler->filter('[data-copy-status]')->count());
    }

    public function test_a_visit_of_the_link_shows_as_opened(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::createOne(['name' => 'Anna Muster']);

        $this->client->request('GET', '/einladung/'.$invitation->token());
        self::assertResponseIsSuccessful();

        $row = self::row($this->client->request('GET', self::URL), 'Anna Muster');
        self::assertSame(['geöffnet'], self::pills($row));
        self::assertMatchesRegularExpression('/\d{4}, \d{2}:\d{2}$/', $row->filter('td')->eq(3)->text());
    }

    public function test_extending_an_expired_invitation_makes_the_link_work_again(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::new()->expired()->create(['name' => 'Anna Muster']);
        $this->client->request('GET', '/einladung/'.$invitation->token());
        self::assertResponseStatusCodeSame(404);

        $this->client->submit($this->screen($invitation)->selectButton('Verlängern')->form());

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects(self::URL.'/'.$invitation->id());
        self::assertStringStartsWith('Einladung für Anna Muster verlängert.', $this->client->followRedirect()->filter('.toast')->text());
        $this->client->request('GET', '/einladung/'.$invitation->token());
        self::assertResponseIsSuccessful();
    }

    public function test_a_locked_invitation_is_final(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::createOne(['name' => 'Anna Muster', 'email' => 'anna@example.ch']);
        $crawler = $this->screen($invitation);
        $extend = $crawler->selectButton('Verlängern')->form();
        $lock = $crawler->filter('#invitation-lock-'.$invitation->id());
        self::assertStringContainsString('nicht rückgängig', $lock->filter('.modal__body')->text());

        $this->client->submit($lock->filter('form[method="post"]')->form());

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects(self::URL);
        self::assertSame('Einladung für Anna Muster gesperrt.', $this->client->followRedirect()->filter('.toast')->text());
        $this->client->request('GET', '/einladung/'.$invitation->token());
        self::assertResponseStatusCodeSame(404);

        $crawler = $this->screen($invitation);
        self::assertSame(['offen', 'Gesperrt'], self::pills($crawler->filter('.record-header')));
        self::assertSame(0, $crawler->selectButton('Verlängern')->count());
        self::assertSame(0, $crawler->selectButton('Einladung per E-Mail senden')->count());
        self::assertSame(0, $crawler->filter('[commandfor^="invitation-lock-"]')->count());

        // A page that was open before the lock still has the button.
        $before = $this->expiry($invitation);
        $this->client->submit($extend);
        self::assertResponseRedirects(self::URL.'/'.$invitation->id());
        self::assertStringContainsString('lässt sich nicht verlängern', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame($before, $this->expiry($invitation));
    }

    public function test_a_deleted_invitation_is_gone(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::createOne(['name' => 'Anna Muster']);
        $crawler = $this->client->request('GET', self::URL);

        $this->client->submit($crawler->filter('#invitation-delete-'.$invitation->id().' form[method="post"]')->form());

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects(self::URL);
        self::assertSame('Einladung für Anna Muster gelöscht.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(0, $this->invitationCount());
    }

    public function test_sending_puts_one_mail_to_the_address(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::createOne(['name' => 'Anna Muster', 'email' => 'anna@example.ch']);

        $this->client->submit($this->screen($invitation)->selectButton('Einladung per E-Mail senden')->form());

        self::assertResponseStatusCodeSame(303);
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertNotNull($mail);
        self::assertEmailAddressContains($mail, 'To', 'anna@example.ch');
        self::assertResponseRedirects(self::URL.'/'.$invitation->id());
        self::assertSame('Einladung an Anna Muster gesendet.', $this->client->followRedirect()->filter('.toast')->text());
    }

    public function test_an_expired_invitation_is_not_sent(): void
    {
        $this->logInAs(AdminRole::Editor);
        $usable = InvitationFactory::createOne(['name' => 'Anna Muster', 'email' => 'anna@example.ch']);
        $expired = InvitationFactory::new()->expired()->create(['name' => 'Fabio Beispiel', 'email' => 'fabio@example.ch']);
        self::assertSame(0, $this->screen($expired)->selectButton('Einladung per E-Mail senden')->count());
        $token = $this->screen($usable)->selectButton('Einladung per E-Mail senden')->form()->getValues()['_token'];

        $this->client->request('POST', self::URL.'/'.$expired->id().'/senden', ['_token' => $token]);

        self::assertEmailCount(0);
        self::assertStringContainsString('lässt sich nicht senden', $this->client->followRedirect()->filter('.toast')->text());
    }

    public function test_a_wrong_csrf_token_changes_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::createOne(['name' => 'Anna Muster', 'email' => 'anna@example.ch', 'profession' => Profession::Other]);
        $before = $this->connection->fetchAssociative('SELECT * FROM contribution_invitations');

        foreach (['verlaengern', 'sperren', 'loeschen', 'senden'] as $action) {
            $this->client->request('POST', self::URL.'/'.$invitation->id().'/'.$action, ['_token' => 'falsch']);

            self::assertEmailCount(0);
            self::assertResponseRedirects(self::URL.'/'.$invitation->id(), null, $action);
            self::assertStringContainsString('Das hat nicht geklappt', $this->client->followRedirect()->filter('.toast')->text(), $action);
        }
        self::assertSame($before, $this->connection->fetchAssociative('SELECT * FROM contribution_invitations'));
    }

    public function test_an_invitation_without_a_submission_has_no_answers(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->screen(InvitationFactory::createOne());

        self::assertSelectorNotExists('#submission-card');
    }

    public function test_the_answers_stand_below_their_questions(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::new()->started()->create();
        QuestionnaireSubmissionFactory::new()->answers([
            'full_name' => 'Anna <script>alert(1)</script>',
            'profession' => 'officiant',
            'location' => ['text' => 'Unser Garten, Stäfa', 'venue' => null],
            'ceremony_place' => "Unter der Linde.\nOder im Saal.",
            'dj_noise_curfew' => 'Ab 2 Uhr leise.',
            'links' => ['https://www.youtube.com/watch?v=abc', 'javascript:alert(1)'],
            'media_rights' => true,
        ], 5)->create(['invitation' => $invitation]);

        $crawler = $this->screen($invitation);

        self::assertStringContainsString('Schritt 5 von 7', $crawler->filter('.card__body')->last()->text());
        self::assertCount(7, $crawler->filter('.card__body h3'));
        self::assertStringContainsString('Anna &lt;script&gt;alert(1)&lt;/script&gt;', (string) $this->client->getResponse()->getContent());
        self::assertSame('Freie Trauung', self::property($crawler, 'Was ist deine Tätigkeit?')->text());
        self::assertSame('Unser Garten, Stäfa (Nicht aus der Liste gewählt)', self::property($crawler, 'Um welche Location geht es?')->text());
        self::assertSame('–', self::property($crawler, 'Firma')->text());
        self::assertSame('Ja', self::property($crawler, 'Ich habe die Rechte an den Fotos und Videos und erlaube die Verwendung im Beitrag und beim Bewerben des Beitrags.')->text());

        // The answer of a profession that is no longer chosen stays; its other questions do not show.
        $labels = $crawler->filter('.property__label')->each(static fn (Crawler $label): string => $label->text());
        self::assertCount(1, array_filter($labels, static fn (string $label): bool => str_ends_with($label, '(Frage für DJ und Musik)')));
        self::assertStringContainsString('Ab 2 Uhr leise.', $crawler->filter('.card__body')->last()->text());

        $links = self::property($crawler, 'Links zu deinen Videos und Fotos');
        self::assertSame(['https://www.youtube.com/watch?v=abc'], $links->filter('a')->each(static fn (Crawler $link): ?string => $link->attr('href')));
        self::assertStringContainsString('javascript:alert(1)', $links->text());
    }

    public function test_the_answers_of_a_guide_stand_below_the_copied_questions(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::new()->started()->create(['kind' => InvitationKind::Guide]);
        QuestionnaireSubmissionFactory::new()->answers([
            'questions' => ['Was heisst <b>früh</b>?', 'Was kostet {das}?'],
            'writing' => 'questions',
            'question_1' => 'Ein Jahr vorher.',
        ], 2)->create(['invitation' => $invitation]);

        $crawler = $this->screen($invitation);

        self::assertSame('Entlang der Fragen', self::property($crawler, 'Wie möchtest du schreiben?')->text());
        self::assertSame('Ein Jahr vorher.', self::property($crawler, 'Was heisst <b>früh</b>?')->text());
        self::assertSame('–', self::property($crawler, 'Was kostet {das}?')->text());
        self::assertStringContainsString('Was heisst &lt;b&gt;früh&lt;/b&gt;?', (string) $this->client->getResponse()->getContent());
    }

    public function test_a_sent_questionnaire_shows_when_it_came(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::new()->submitted()->create(['email' => 'anna@example.ch']);
        QuestionnaireSubmissionFactory::new()->answers(['full_name' => 'Anna Muster'], 7)->submitted()->create(['invitation' => $invitation]);

        $page = $this->screen($invitation);

        self::assertStringContainsString('Abgeschickt am ', $page->filter('[aria-labelledby="submission-card"]')->text());
        self::assertSame(0, $page->selectButton('Einladung per E-Mail senden')->count());
    }

    public function test_the_uploaded_files_stand_in_a_panel_of_their_own(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::new()->started()->create();
        self::assertCount(0, $this->screen($invitation)->filter('#files-card'));

        $jpeg = QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'Fest.jpg', TestImages::jpeg());
        $heic = QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'IMG_1.HEIC', QuestionnaireFiles::heic(), 'image/heic');
        $crawler = $this->screen($invitation);

        $address = self::URL.'/'.$invitation->id().'/dateien/';
        $rows = $crawler->filter('[aria-labelledby="files-card"] tbody tr');
        self::assertCount(2, $rows);
        $photo = $rows->eq(0);
        self::assertStringContainsString('Fest.jpg', $photo->text());
        self::assertSame($address.$jpeg.'/vorschau', $photo->filter('img')->attr('src'));
        self::assertSame([$address.$jpeg.'/original', $address.$jpeg.'/herunterladen'], $photo->filter('a')->extract(['href']));
        self::assertStringContainsString('Foto', $photo->text());
        self::assertStringContainsString('MB', $photo->text());
        $placeholder = $rows->eq(1);
        self::assertCount(0, $placeholder->filter('img'));
        self::assertStringContainsString('keine Vorschau', $placeholder->text());
        self::assertSame([$address.$heic.'/herunterladen'], $placeholder->filter('a')->extract(['href']));
        self::assertSame('Herunterladen IMG_1.HEIC', $placeholder->filter('a')->text());
    }

    public function test_a_complete_video_plays_and_an_unfinished_one_only_says_so(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = InvitationFactory::new()->started()->create();
        $complete = StoredFileFactory::new()->video(1000, 1000)->create(['invitation' => $invitation, 'originalName' => 'Fest.mp4']);
        StoredFileFactory::new()->video(1000, 400)->create(['invitation' => $invitation, 'originalName' => 'Halb.mov']);

        $rows = $this->screen($invitation)->filter('[aria-labelledby="files-card"] tbody tr');

        $address = self::URL.'/'.$invitation->id().'/dateien/'.$complete->id();
        $video = $rows->eq(0)->filter('video[controls][preload="none"]');
        self::assertSame($address.'/original', $video->attr('src'));
        self::assertSame('Fest.mp4', $video->attr('aria-label'));
        self::assertSame([$address.'/herunterladen'], $rows->eq(0)->filter('a')->extract(['href']));
        self::assertStringContainsString('Halb.mov', $rows->eq(1)->text());
        self::assertStringContainsString('unvollständig', $rows->eq(1)->text());
        self::assertCount(0, $rows->eq(1)->filter('a, video'));
    }

    public function test_unknown_invitations_are_404(): void
    {
        $this->logInAs(AdminRole::Editor);
        $unknown = EntityId::generate();

        $this->client->request('GET', self::URL.'/'.$unknown);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', self::URL.'/'.$unknown.'/sperren');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', self::URL.'/nicht-eine-id');
        self::assertResponseStatusCodeSame(404);
    }

    private static function venue(string $name): Venue
    {
        return VenueFactory::new()->withoutLocation(null)->create(['name' => $name]);
    }

    /**
     * @param array<string, string> $input
     */
    private function submitNew(array $input): Crawler
    {
        $form = $this->client->request('GET', self::URL.'/neu')->filter('form[name="invitation"]')->form();
        $values = [];
        foreach ($input as $field => $value) {
            $values['invitation['.$field.']'] = $value;
        }

        return $this->client->submit($form, $values);
    }

    private function screen(Invitation $invitation): Crawler
    {
        $crawler = $this->client->request('GET', self::URL.'/'.$invitation->id());
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private static function row(Crawler $crawler, string $name): Crawler
    {
        return $crawler->filter('#invitation-list tbody tr')->reduce(static fn (Crawler $row): bool => $row->filter('td a')->text() === $name);
    }

    private static function property(Crawler $crawler, string $label): Crawler
    {
        return $crawler->filter('.property')->reduce(static fn (Crawler $property): bool => $property->filter('.property__label')->text() === $label)->filter('.property__value');
    }

    /**
     * @return list<string>
     */
    private static function pills(Crawler $crawler): array
    {
        return $crawler->filter('.pill')->each(static fn (Crawler $pill): string => $pill->text());
    }

    private function expiry(Invitation $invitation): string
    {
        return (string) $this->connection->fetchOne('SELECT expires_at FROM contribution_invitations WHERE id = ?', [$invitation->id()]);
    }

    private function invitationCount(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM contribution_invitations');
    }
}
