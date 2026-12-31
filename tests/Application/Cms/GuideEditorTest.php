<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Tests\Support\Admin\AdminSession;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;

/**
 * The guide screens of #80: an author, then a guide with a venue list "Freie Trauung möglich" (the pasted
 * `/locations` address, `ceremony[]=free_ceremony` in `Search\ReadModel\SearchCriteria::PARAMS`), two FAQ
 * rows and today's date; the no-op save, the stale token, the handler's and the form's refusals on their
 * fields, the delete with a good and a bad token, and the guards.
 */
final class GuideEditorTest extends WebTestCase
{
    use AdminSession {
        setUp as private startAdminSession;
        tearDown as private endAdminSession;
    }
    use Factories;

    private const string NEW = '/admin/ratgeber/neu';
    private const string UNKNOWN = '01890000-0000-7000-8000-000000000000';

    protected function setUp(): void
    {
        $this->startAdminSession();
    }

    protected function tearDown(): void
    {
        $this->endAdminSession();
    }

    public function test_anonymous_is_sent_to_the_login(): void
    {
        foreach (['/admin/ratgeber', self::NEW, '/admin/ratgeber/'.self::UNKNOWN] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/admin/login', message: $url);
        }
        $this->client->request('POST', '/admin/ratgeber/'.self::UNKNOWN.'/loeschen');
        self::assertResponseRedirects('/admin/login');
    }

    public function test_an_editor_creates_a_guide_with_a_venue_list_and_finds_it_live_in_the_list(): void
    {
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor();

        $id = $this->create($author);

        $crawler = $this->client->followRedirect();
        self::assertSame('«Freie Trauung in der Schweiz» gespeichert.', $crawler->filter('.toast')->text());
        self::assertSame('Freie Trauung in der Schweiz', $crawler->filter('.record-header h1')->text());
        $row = $this->connection->fetchAssociative('SELECT slug, title, h1, criteria, list_heading, faq, author_id, published_on FROM guides WHERE id = ?', [$id]);
        self::assertIsArray($row);
        self::assertSame(['freie-trauung', 'Freie Trauung: Locations und Tipps', 'Freie Trauung in der Schweiz'], [$row['slug'], $row['title'], $row['h1']]);
        self::assertSame(['ceremony' => ['free_ceremony']], json_decode((string) $row['criteria'], true));
        self::assertSame('Locations mit freier Trauung', $row['list_heading']);
        self::assertSame(
            [['answer' => 'Ja, *überall*.', 'question' => 'Geht das draussen?'], ['answer' => 'Eine Traurednerin.', 'question' => 'Wer traut uns?']],
            json_decode((string) $row['faq'], true),
        );
        self::assertSame([$author, self::today()], [$row['author_id'], $row['published_on']]);
        self::assertSame(1, $this->auditRows());

        // The editor shows the stored list as a query, the entries, then three blank rows.
        self::assertSame('ceremony[]=free_ceremony', $crawler->filter('#guide_criteria')->attr('value'));
        self::assertSame('Geht das draussen?', $crawler->filter('#guide_faqRows_0_question')->attr('value'));
        self::assertCount(5, $crawler->filter('#guide-form fieldset.venue-card__row'));

        $list = $this->client->request('GET', '/admin/ratgeber');
        self::assertResponseIsSuccessful();
        self::assertSame(
            [['Freie Trauung in der Schweiz', 'freie-trauung', 'Anna Muster', (new \DateTimeImmutable(self::today()))->format('d.m.Y'), 'Live']],
            $list->filter('#guide-list tbody tr')->each(static fn (Crawler $tr): array => $tr->filter('td')->each(static fn (Crawler $cell): string => $cell->text())),
        );
        self::assertSame('/admin/ratgeber/'.$id, $list->filter('#guide-list a')->attr('href'));
        self::assertSame('/admin/ratgeber/autoren', $list->filter('a.btn[href="/admin/ratgeber/autoren"]')->attr('href'));
        self::assertSame('Hochzeitstipps', $list->filter('.sidebar__item[aria-current="page"] .sidebar__label')->text());
    }

    public function test_an_unchanged_save_writes_no_audit_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create($this->createAuthor());

        $this->client->submit($this->form('/admin/ratgeber/'.$id));

        self::assertResponseRedirects('/admin/ratgeber/'.$id, 303);
        self::assertSame('Keine Änderungen an «Freie Trauung in der Schweiz».', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(1, $this->auditRows());
    }

    public function test_position_reorders_and_remove_drops_an_entry(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create($this->createAuthor());
        $form = $this->form('/admin/ratgeber/'.$id);
        $remove = $form['guide[faqRows][0][remove]'];
        self::assertInstanceOf(ChoiceFormField::class, $remove);
        $remove->tick();

        $this->client->submit($form, [
            'guide[faqRows][2][question]' => 'Was kostet das?',
            'guide[faqRows][2][answer]' => 'Je nach Location.',
            'guide[faqRows][2][position]' => '1',
        ]);

        self::assertResponseRedirects('/admin/ratgeber/'.$id, 303);
        self::assertSame(
            ['Was kostet das?', 'Wer traut uns?'],
            array_column((array) json_decode((string) $this->connection->fetchOne('SELECT faq FROM guides WHERE id = ?', [$id]), true), 'question'),
        );
    }

    public function test_a_stale_token_is_a_conflict_that_keeps_the_input(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create($this->createAuthor());
        $form = $this->form('/admin/ratgeber/'.$id);
        $this->connection->executeStatement("UPDATE guides SET h1 = 'Von jemand anderem', updated_at = updated_at + interval '5 seconds' WHERE id = ?", [$id]);

        $crawler = $this->client->submit($form, ['guide[h1]' => 'Meine Überschrift']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('Meine Überschrift', $crawler->filter('#guide_h1')->attr('value'));
        self::assertSame('/admin/ratgeber/'.$id, $crawler->filter('.content-editor__stale a')->attr('href'));
        self::assertSame('Von jemand anderem', $this->connection->fetchOne('SELECT h1 FROM guides WHERE id = ?', [$id]));
    }

    public function test_a_taken_slug_is_refused_on_its_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor();
        $this->create($author);

        $crawler = $this->client->submit($this->form(self::NEW), $this->values($author, ['guide[h1]' => 'Noch eine freie Trauung']));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Diesen Slug hat schon ein anderer Hochzeitstipp.', $crawler->filter('#guide_slug')->ancestors()->first()->text());
        self::assertSame('Noch eine freie Trauung', $crawler->filter('#guide_h1')->attr('value'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM guides'));
    }

    public function test_the_reserved_slug_and_a_bad_slug_are_refused_on_the_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor();

        $crawler = $this->client->submit($this->form(self::NEW), $this->values($author, ['guide[slug]' => 'autor']));
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Der Slug «autor» ist für die Seiten der Autor:innen reserviert.', $crawler->filter('#guide_slug')->ancestors()->first()->text());

        $crawler = $this->client->submit($this->form(self::NEW), $this->values($author, ['guide[slug]' => 'Freie Trauung']));
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Nur Kleinbuchstaben, Ziffern und einzelne Bindestriche', $crawler->filter('#guide_slug')->ancestors()->first()->text());

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM guides'));
        self::assertSame(0, $this->auditRows());
    }

    public function test_a_half_filled_faq_row_and_an_unreadable_filter_are_field_errors(): void
    {
        $this->logInAs(AdminRole::Editor);
        $author = $this->createAuthor();

        $crawler = $this->client->submit($this->form(self::NEW), $this->values($author, [
            'guide[faqRows][1][answer]' => '',
            'guide[criteria]' => '/locations?ceremony[][]=free_ceremony',
        ]));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Bitte eine Antwort eingeben.', $crawler->filter('#guide_faqRows_1_answer')->ancestors()->filter('.field')->first()->text());
        self::assertStringContainsString('Diese Adresse lässt sich nicht als Filter lesen.', $crawler->filter('#guide_criteria')->ancestors()->first()->text());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM guides'));
    }

    public function test_a_video_link_is_saved_shown_and_refused_on_its_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create($this->createAuthor());

        $crawler = $this->client->submit($this->form('/admin/ratgeber/'.$id), ['guide[videoUrl]' => 'https://example.ch/film']);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Nur Links zu einem Video auf YouTube oder Vimeo.', $crawler->filter('#guide_videoUrl')->ancestors()->first()->text());

        $this->client->submit($this->form('/admin/ratgeber/'.$id), ['guide[videoUrl]' => 'https://youtu.be/dQw4w9WgXcQ']);
        self::assertResponseRedirects('/admin/ratgeber/'.$id, 303);
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $this->client->followRedirect()->filter('#guide_videoUrl')->attr('value'));

        // The stored link sent back unchanged is no change.
        $this->client->submit($this->form('/admin/ratgeber/'.$id));
        self::assertSame(2, $this->auditRows());
    }

    public function test_delete_with_a_good_token_removes_the_guide_and_a_bad_token_keeps_it(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create($this->createAuthor());
        $delete = $this->client->request('GET', '/admin/ratgeber/'.$id)->filter('form#guide-delete-form')->form();

        $this->client->submit($delete, ['_token' => 'falsch']);
        self::assertResponseRedirects('/admin/ratgeber/'.$id, 303);
        self::assertSame('Das hat nicht geklappt. Lade die Seite neu und versuche es noch einmal.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM guides'));

        $this->client->submit($this->client->request('GET', '/admin/ratgeber/'.$id)->filter('form#guide-delete-form')->form());
        self::assertResponseRedirects('/admin/ratgeber', 303);
        $list = $this->client->followRedirect();
        self::assertSame('«Freie Trauung in der Schweiz» gelöscht.', $list->filter('.toast')->text());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM guides'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors'));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type = 'guide' AND command LIKE '%DeleteGuide'"));
    }

    public function test_an_unknown_id_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/ratgeber/'.self::UNKNOWN);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/admin/ratgeber/'.self::UNKNOWN);
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/admin/ratgeber/'.self::UNKNOWN.'/loeschen');
        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_saved_record_links_its_preview_and_a_new_one_does_not(): void
    {
        $this->logInAs(AdminRole::Editor);
        self::assertCount(0, $this->client->request('GET', self::NEW)->filter('a[href$="/vorschau"]'));

        $url = '/admin/ratgeber/'.$this->create($this->createAuthor());

        $link = $this->client->request('GET', $url)->filter('a[href$="/vorschau"]');
        self::assertCount(1, $link);
        self::assertSame([$url.'/vorschau', 'Vorschau'], [$link->attr('href'), $link->text()]);
    }

    /**
     * Creates Anna Muster through the author form and answers her id.
     */
    private function createAuthor(): string
    {
        $form = $this->client->request('GET', '/admin/ratgeber/autoren/neu')->filter('form#author-form')->form();
        $this->client->submit($form, ['author[name]' => 'Anna Muster', 'author[slug]' => 'anna-muster']);
        self::assertResponseStatusCodeSame(303);

        return substr((string) $this->client->getResponse()->headers->get('Location'), \strlen('/admin/ratgeber/autoren/'));
    }

    /**
     * Creates the guide through the form and answers its id.
     */
    private function create(string $author): string
    {
        $this->client->submit($this->form(self::NEW), $this->values($author));
        self::assertResponseStatusCodeSame(303);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/admin/ratgeber/[0-9a-f-]{36}$#', $location);

        return substr($location, \strlen('/admin/ratgeber/'));
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function values(string $author, array $overrides = []): array
    {
        return [
            'guide[h1]' => 'Freie Trauung in der Schweiz',
            'guide[slug]' => 'freie-trauung',
            'guide[title]' => 'Freie Trauung: Locations und Tipps',
            'guide[metaDescription]' => 'Wo eine freie Trauung möglich ist und was du planen musst.',
            'guide[intro]' => 'Eine freie Trauung passt zu dir?',
            'guide[body]' => "## Was ist eine freie Trauung?\n\nEine Zeremonie ohne Standesamt.\n\n### Wo?\n\nFast überall.",
            'guide[criteria]' => 'https://hochzeitslocation.ch/locations?ceremony%5B%5D=free_ceremony',
            'guide[listHeading]' => 'Locations mit freier Trauung',
            'guide[authorId]' => $author,
            'guide[publishedOn]' => self::today(),
            'guide[faqRows][0][question]' => 'Geht das draussen?',
            'guide[faqRows][0][answer]' => 'Ja, *überall*.',
            'guide[faqRows][1][question]' => 'Wer traut uns?',
            'guide[faqRows][1][answer]' => 'Eine Traurednerin.',
            ...$overrides,
        ];
    }

    private function form(string $url): Form
    {
        return $this->client->request('GET', $url)->filter('form#guide-form')->form();
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type = 'guide'");
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Zurich')))->format('Y-m-d');
    }
}
