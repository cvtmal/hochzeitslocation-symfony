<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Admin\ValueObject\AdminRole;
use App\Contributions\Entity\Invitation;
use App\Contributions\FileStore;
use App\Contributions\ValueObject\InvitationKind;
use App\Factory\InvitationFactory;
use App\Factory\QuestionnaireSubmissionFactory;
use App\Factory\StoredFileFactory;
use App\Factory\TopicFactory;
use App\Factory\VenueFactory;
use App\Media\MediaPaths;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;

/**
 * The panel "Erfahrungsbericht" or "Hochzeitstipp" of an invitation (#106, #108, R-96, R-102, R-107).
 */
final class InvitationTakeOverTest extends WebTestCase
{
    use AdminSession {
        tearDown as private endSession;
    }
    use Factories;

    private const string URL = '/admin/einladungen/';
    private const string PANEL = '[aria-labelledby="takeover-card"]';

    /** @var list<string> invitations with files on disk */
    private array $withFiles = [];

    protected function tearDown(): void
    {
        if ([] !== $this->withFiles) {
            $paths = self::getContainer()->get(MediaPaths::class);
            self::assertInstanceOf(MediaPaths::class, $paths);
            array_map(self::store()->removeAll(...), $this->withFiles);
            MediaFiles::removeDirectory($paths->mediaRoot().'/articles');
            MediaFiles::removeDirectory($paths->articleImageDirectory());
        }
        $this->endSession();
    }

    public function test_an_anonymous_visitor_is_sent_to_the_login(): void
    {
        $this->client->request('POST', self::URL.EntityId::generate().'/uebernehmen');

        self::assertResponseRedirects('/admin/login');
    }

    public function test_the_panel_waits_for_the_sent_questionnaire(): void
    {
        $this->logInAs(AdminRole::Editor);
        $begun = InvitationFactory::new()->started()->create();
        QuestionnaireSubmissionFactory::new()->answers(['full_name' => 'Anna Muster'], 2)->create(['invitation' => $begun]);
        $guide = InvitationFactory::new()->started()->create(['kind' => InvitationKind::Guide, 'topic' => TopicFactory::createOne()]);
        QuestionnaireSubmissionFactory::new()->answers(['full_name' => 'Anna Muster'], 2)->create(['invitation' => $guide]);

        self::assertCount(0, $this->screen($begun)->filter(self::PANEL));
        self::assertCount(0, $this->screen($guide)->filter(self::PANEL));
    }

    public function test_one_click_makes_a_draft_and_nothing_is_public(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue();
        $invitation = self::sent(['text' => 'Moschti Stäfa', 'venue' => $venue->id()]);
        $panel = $this->screen($invitation)->filter(self::PANEL);
        self::assertSame('Moschti Stäfa', $panel->filter('.property__value')->text());
        self::assertCount(0, $this->client->getCrawler()->filter('[name="take_over[venue]"]'));

        $this->client->submit($this->form());

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects(self::URL.$invitation->id());
        $crawler = $this->client->followRedirect();
        self::assertSame('Entwurf angelegt. Nichts ist veröffentlicht.', $crawler->filter('.toast')->text());
        self::assertCount(0, $crawler->selectButton('Als Entwurf übernehmen'));
        $report = $this->connection->fetchAssociative('SELECT r.id, r.slug, r.published_on, r.venue_id, a.name, a.slug AS author FROM expert_reports r JOIN authors a ON a.id = r.author_id');
        self::assertIsArray($report);
        self::assertSame([null, $venue->id(), 'Anna Muster'], [$report['published_on'], $report['venue_id'], $report['name']]);
        $this->client->click($crawler->filter(self::PANEL)->selectLink('Erfahrungsbericht öffnen')->link());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $report['id'], $this->client->getRequest()->getPathInfo());

        foreach (['/ratgeber/autor/'.$report['author'], '/profi-empfehlungen/'.$report['slug']] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function test_one_click_makes_a_guide_with_its_pictures(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = self::sentGuide();
        $jpeg = TestImages::jpeg(400, 200);
        $this->photo($invitation, 'torte.jpg', $jpeg);
        $this->photo($invitation, 'tisch.jpg', $jpeg);
        $this->photo($invitation, 'IMG_1.HEIC', QuestionnaireFiles::heic(), 'image/heic');
        $panel = $this->screen($invitation)->filter(self::PANEL);
        self::assertSame('Hochzeitstipp', $panel->filter('h2')->text());
        self::assertCount(0, $panel->filter('.property, [name="take_over[venue]"]'), 'A guide has no location.');

        $this->client->submit($this->form());

        self::assertResponseRedirects(self::URL.$invitation->id());
        $crawler = $this->client->followRedirect();
        self::assertSame('Entwurf angelegt. Nichts ist veröffentlicht.', $crawler->filter('.toast')->text());
        $panel = $crawler->filter(self::PANEL);
        self::assertSame(['torte.jpg', 'tisch.jpg'], $panel->filter('tbody td:first-child')->each(static fn (Crawler $cell): string => $cell->text()));
        self::assertEqualsCanonicalizing(
            array_map(static fn (mixed $basename): string => \sprintf('![Beschreibung](bild:%s)', \is_string($basename) ? $basename : ''), $this->basenames()),
            $panel->filter('code')->each(static fn (Crawler $line): string => $line->text()),
        );
        self::assertCount(2, $panel->filter('code'));
        self::assertStringContainsString('nicht lesen lässt: IMG_1.HEIC.', $panel->text());
        self::assertCount(0, $panel->filter('form'), 'Nothing is left to take over.');

        $guide = $this->connection->fetchAssociative('SELECT id, slug, published_on FROM guides');
        self::assertIsArray($guide);
        self::assertNull($guide['published_on']);
        $this->client->click($panel->selectLink('Hochzeitstipp öffnen')->link());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString((string) $guide['id'], $this->client->getRequest()->getPathInfo());
        $this->client->request('GET', '/ratgeber/'.$guide['slug']);
        self::assertResponseStatusCodeSame(404);
    }

    public function test_pictures_left_for_later_are_taken_by_the_button(): void
    {
        $this->logInAs(AdminRole::Editor);
        $invitation = self::sentGuide();
        $this->screen($invitation);
        $this->client->submit($this->form());
        $this->photo($invitation, 'torte.jpg', TestImages::jpeg(400, 200));
        $form = $this->screen($invitation)->filter(self::PANEL)->selectButton('Weitere Bilder übernehmen (1)')->form();

        $this->client->request('POST', $form->getUri(), ['_token' => 'falsch']);

        self::assertStringContainsString('Das hat nicht geklappt', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame([], $this->basenames());

        $this->client->submit($form);

        self::assertResponseRedirects(self::URL.$invitation->id());
        $crawler = $this->client->followRedirect();
        self::assertSame('Ein Bild übernommen.', $crawler->filter('.toast')->text());
        self::assertCount(1, $this->basenames());
        self::assertCount(1, $crawler->filter(self::PANEL.' code'));
        self::assertCount(0, $crawler->filter(self::PANEL.' form'));
    }

    public function test_free_text_asks_for_the_venue_first(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue();
        $invitation = self::sent(['text' => 'Unser Garten, Stäfa', 'venue' => null]);
        $this->screen($invitation);

        $this->client->submit($this->form());

        self::assertSame('Wähle zuerst die Location.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(0, $this->reports());

        $this->client->submit($this->form(), ['take_over[venue]' => $venue->id()]);

        self::assertSame('Entwurf angelegt. Nichts ist veröffentlicht.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame($venue->id(), $this->connection->fetchOne('SELECT venue_id FROM expert_reports'));
    }

    public function test_a_page_that_was_open_before_makes_no_second_draft(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->screen(self::sent(['text' => 'Moschti Stäfa', 'venue' => self::venue()->id()]));
        $form = $this->form();
        $this->client->submit($form);

        $this->client->submit($form);

        self::assertStringContainsString('gibt es schon einen Entwurf', $this->client->followRedirect()->filter('.toast')->last()->text());
        self::assertSame(1, $this->reports());
    }

    public function test_a_wrong_token_or_an_unknown_author_changes_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->screen(self::sent(['text' => 'Moschti Stäfa', 'venue' => self::venue()->id()]));
        $form = $this->form();
        $values = $form->getPhpValues()['take_over'];

        foreach ([['_token' => 'falsch'] + $values, ['author' => EntityId::generate()] + $values] as $posted) {
            $this->client->request('POST', $form->getUri(), ['take_over' => $posted]);

            self::assertStringContainsString('Das hat nicht geklappt', $this->client->followRedirect()->filter('.toast')->text());
            self::assertSame(0, $this->reports());
        }
    }

    public function test_an_unknown_invitation_is_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('POST', self::URL.EntityId::generate().'/uebernehmen');

        self::assertResponseStatusCodeSame(404);
    }

    private static function venue(): Venue
    {
        return VenueFactory::createOne(['name' => 'Moschti Stäfa']);
    }

    /**
     * @param array{text: string, venue: string|null} $location
     */
    private static function sent(array $location): Invitation
    {
        $invitation = InvitationFactory::new()->submitted()->create();
        QuestionnaireSubmissionFactory::new()
            ->answers(['full_name' => 'Anna Muster', 'profession' => 'dj_music', 'portrait' => 'Ich lege auf.', 'location' => $location], 7)
            ->submitted()
            ->create(['invitation' => $invitation]);

        return $invitation;
    }

    private static function sentGuide(): Invitation
    {
        $invitation = InvitationFactory::new()->submitted()->create(['kind' => InvitationKind::Guide, 'topic' => TopicFactory::createOne()]);
        QuestionnaireSubmissionFactory::new()
            ->answers(['full_name' => 'Anna Muster', 'profession' => 'dj_music', 'portrait' => 'Ich lege auf.', 'free_text' => 'Die Torte kommt spät.'], 4)
            ->submitted()
            ->create(['invitation' => $invitation]);

        return $invitation;
    }

    private function photo(Invitation $invitation, string $name, string $bytes, string $mimeType = 'image/jpeg'): void
    {
        $this->withFiles[] = $invitation->id();
        $file = StoredFileFactory::createOne(['invitation' => $invitation, 'originalName' => $name, 'size' => \strlen($bytes), 'mimeType' => $mimeType]);
        $source = tempnam(sys_get_temp_dir(), 'take-over-photo-');
        self::assertIsString($source);
        file_put_contents($source, $bytes);
        self::store()->put($invitation->id(), $file->storedName(), $source, $mimeType);
        unlink($source);
    }

    private static function store(): FileStore
    {
        $store = self::getContainer()->get(FileStore::class);
        self::assertInstanceOf(FileStore::class, $store);

        return $store;
    }

    /**
     * @return list<mixed>
     */
    private function basenames(): array
    {
        return $this->connection->fetchFirstColumn('SELECT basename FROM article_images');
    }

    private function screen(Invitation $invitation): Crawler
    {
        $crawler = $this->client->request('GET', self::URL.$invitation->id());
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function form(): Form
    {
        return $this->client->getCrawler()->selectButton('Als Entwurf übernehmen')->form();
    }

    private function reports(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports');
    }
}
