<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Cms\Command\SaveLandingPage;
use App\Tests\Support\Admin\AdminSession;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Form;

/**
 * The landing editor of #76: the page with its facts and the search-result preview, a save
 * (303, one audit row), the no-op save, the refused slugs (422), the stale token (409, P10),
 * a slug change, the FAQ and section rows, a new region page, and the login for anyone else.
 */
final class LandingPageEditorTest extends WebTestCase
{
    use AdminSession;

    public function test_anonymous_is_sent_to_the_login(): void
    {
        $this->client->request('GET', '/admin/landingpages/'.$this->idOf('zuerich'));
        self::assertResponseRedirects('/admin/login');

        $this->client->request('GET', '/admin/landingpages/neu?region=zuerich');
        self::assertResponseRedirects('/admin/login');
    }

    public function test_the_editor_shows_the_page_with_its_defaults(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', $this->editor('zuerich'));

        self::assertResponseIsSuccessful();
        self::assertSame('Zürich bearbeiten', $crawler->filter('h1')->text());
        self::assertSame('Landingpages', $crawler->filter('.sidebar [aria-current="page"] .sidebar__label')->text());
        self::assertSame('zuerich', $crawler->filter('#landing_page_editor_slug')->attr('value'));
        $placeholder = $crawler->filter('#landing_page_editor_title')->attr('placeholder');
        self::assertNotEmpty($placeholder);
        self::assertSame($placeholder, $crawler->filter('[data-serp-target="title"]')->text());
        self::assertSame('title', $crawler->filter('#landing_page_editor_title')->attr('data-serp-source'));
        self::assertStringEndsWith('/zuerich', $crawler->filter('.serp-preview__url')->text());
        self::assertSame('/zuerich', $crawler->filter('.record-header__actions a')->attr('href'));
        self::assertSame('Ein Text-Import überschreibt die Texte dieser Seite.', $crawler->filter('section[aria-labelledby="landing-facts"] p.muted')->text());
        self::assertCount(3, $crawler->filter('input[name^="landing_page_editor[faqRows]"][name$="[question]"]'));
    }

    public function test_the_editor_of_an_unknown_page_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/landingpages/01890000-0000-7000-8000-000000000000');

        self::assertResponseStatusCodeSame(404);
    }

    public function test_a_save_stores_the_texts_and_writes_one_audit_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->idOf('zuerich');

        $this->client->submit($this->form('zuerich'), [
            'landing_page_editor[title]' => 'Hochzeitslocations in Zürich',
            'landing_page_editor[intro]' => 'Heiraten in **Zürich**.',
        ]);

        self::assertResponseStatusCodeSame(303);
        self::assertResponseRedirects('/admin/landingpages/'.$id);
        self::assertSame('«Zürich» gespeichert.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(
            ['title' => 'Hochzeitslocations in Zürich', 'intro' => 'Heiraten in **Zürich**.'],
            $this->connection->fetchAssociative("SELECT title, intro FROM landing_pages WHERE slug = 'zuerich'"),
        );
        self::assertSame([SaveLandingPage::class], $this->auditCommands('zuerich'));
    }

    public function test_an_unchanged_save_dispatches_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->submit($this->form('zuerich'));

        self::assertResponseStatusCodeSame(303);
        self::assertSame('Keine Änderungen an «Zürich».', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame([], $this->auditCommands('zuerich'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedSlugs(): iterable
    {
        yield 'a reserved path' => ['admin', 'Diese Adresse gehört schon zu einem anderen Teil der Website. Bitte wähle einen anderen Slug.'];
        yield 'a public file' => ['media', 'Diese Adresse gehört schon zu einem anderen Teil der Website. Bitte wähle einen anderen Slug.'];
        yield 'another page' => ['bern', 'Diese Adresse hat schon eine andere Landingpage, jetzt oder früher. Bitte wähle einen anderen Slug.'];
        yield 'a combination not of a hall' => ['zuerich/see', 'Ein Slug mit Schrägstrich muss auf «/hochzeitssaal» enden.'];
    }

    #[DataProvider('refusedSlugs')]
    public function test_a_refused_slug_is_a_422_on_the_slug_field(string $slug, string $message): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->submit($this->form('zuerich'), ['landing_page_editor[slug]' => $slug]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame($message, $crawler->filter('#landing_page_editor_slug_error')->text());
        self::assertSame($slug, $crawler->filter('#landing_page_editor_slug')->attr('value'));
        self::assertSame(1, (int) $this->connection->fetchOne("SELECT COUNT(*) FROM landing_pages WHERE slug = 'zuerich'"));
        self::assertSame([], $this->auditCommands('zuerich'));
    }

    public function test_a_stale_page_is_a_conflict_that_keeps_the_input(): void
    {
        $this->logInAs(AdminRole::Editor);
        $form = $this->form('zuerich');
        $this->connection->executeStatement("UPDATE landing_pages SET intro = 'Import', updated_at = updated_at + interval '5 seconds' WHERE slug = 'zuerich'");

        $crawler = $this->client->submit($form, ['landing_page_editor[title]' => 'Mein Titel']);

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('Diese Texte wurden inzwischen geändert.', $crawler->filter('#landing-form')->text());
        self::assertSame('Mein Titel', $crawler->filter('#landing_page_editor_title')->attr('value'));
        self::assertSame($this->editor('zuerich'), $crawler->filter('.content-editor__stale a')->attr('href'));
        self::assertSame(['title' => null, 'intro' => 'Import'], $this->connection->fetchAssociative("SELECT title, intro FROM landing_pages WHERE slug = 'zuerich'"));
    }

    public function test_a_slug_change_says_the_old_address_redirects(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->submit($this->form('zug'), ['landing_page_editor[slug]' => 'zug-und-umgebung']);

        self::assertResponseStatusCodeSame(303);
        $toasts = $this->client->followRedirect()->filter('.toast')->each(static fn (Crawler $toast): string => $toast->text());
        self::assertSame(['«Zug» gespeichert.', 'Die alte Adresse /zug leitet auf /zug-und-umgebung weiter.'], $toasts);
        self::assertSame(['zug'], $this->connection->fetchFirstColumn("SELECT h.slug FROM landing_page_slug_history h JOIN landing_pages p ON p.id = h.landing_page_id WHERE p.slug = 'zug-und-umgebung'"));
    }

    public function test_filled_faq_rows_are_stored_and_empty_rows_dropped(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->submit($this->form('zuerich'), [
            'landing_page_editor[faqRows][1][question]' => 'Wie viele Gäste?',
            'landing_page_editor[faqRows][1][answer]' => 'Bis 200.',
            'landing_page_editor[faqRows][3][question]' => 'Gibt es Parkplätze?',
            'landing_page_editor[faqRows][3][answer]' => 'Ja.',
        ]);

        self::assertResponseStatusCodeSame(303);
        // JSONB keeps its own key order, so the pairs compare as maps.
        self::assertEquals(
            [['question' => 'Wie viele Gäste?', 'answer' => 'Bis 200.'], ['question' => 'Gibt es Parkplätze?', 'answer' => 'Ja.']],
            $this->faq('zuerich'),
        );
        $crawler = $this->client->followRedirect();
        self::assertCount(5, $crawler->filter('input[name^="landing_page_editor[faqRows]"][name$="[question]"]'));
    }

    public function test_a_half_filled_section_is_a_422(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->submit($this->form('zuerich'), ['landing_page_editor[sectionRows][2][heading]' => 'Am See']);

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $crawler->filter('#landing_page_editor_sectionRows_2_body_error'));
        self::assertSame('[]', $this->connection->fetchOne("SELECT sections::text FROM landing_pages WHERE slug = 'zuerich'"));
    }

    public function test_a_region_without_a_page_gets_a_new_one(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->connection->executeStatement("DELETE FROM landing_pages WHERE slug = 'zuercher-oberland'");

        $crawler = $this->client->request('GET', '/admin/landingpages/neu?region=zuercher-oberland');

        self::assertResponseIsSuccessful();
        self::assertSame('zuercher-oberland', $crawler->filter('#landing_page_editor_slug')->attr('value'));
        self::assertCount(0, $crawler->filter('.record-header__actions a'));
        $this->client->submit($crawler->filter('form#landing-form')->form(), ['landing_page_editor[title]' => 'Heiraten im Zürcher Oberland']);

        self::assertResponseStatusCodeSame(303);
        $page = $this->connection->fetchAssociative(
            "SELECT p.id, p.type, p.title, r.slug AS region, pp.slug AS parent FROM landing_pages p JOIN regions r ON r.id = p.region_id LEFT JOIN landing_pages pp ON pp.id = p.parent_id WHERE p.slug = 'zuercher-oberland'",
        );
        self::assertIsArray($page);
        self::assertResponseRedirects('/admin/landingpages/'.$page['id']);
        self::assertSame(['region', 'Heiraten im Zürcher Oberland', 'zuercher-oberland', 'zuerich'], [$page['type'], $page['title'], $page['region'], $page['parent']]);
        self::assertSame(['«Zürcher Oberland» angelegt.'], $this->client->followRedirect()->filter('.toast')->each(static fn (Crawler $toast): string => $toast->text()));
    }

    public function test_a_region_with_a_page_is_sent_to_it_and_an_unknown_region_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/landingpages/neu?region=zuerich');
        self::assertResponseRedirects($this->editor('zuerich'), 303);

        $this->client->request('GET', '/admin/landingpages/neu?region=atlantis');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/admin/landingpages/neu');
        self::assertResponseStatusCodeSame(404);
    }

    private function form(string $slug): Form
    {
        return $this->client->request('GET', $this->editor($slug))->filter('form#landing-form')->form();
    }

    private function editor(string $slug): string
    {
        return '/admin/landingpages/'.$this->idOf($slug);
    }

    private function idOf(string $slug): string
    {
        $id = $this->connection->fetchOne('SELECT id FROM landing_pages WHERE slug = ?', [$slug]);
        self::assertIsString($id);

        return $id;
    }

    /**
     * @return list<string>
     */
    private function auditCommands(string $slug): array
    {
        /* @var list<string> */
        return $this->connection->fetchFirstColumn("SELECT command FROM admin_audit_log WHERE subject_type = 'landing_page' AND subject_id = ?", [$slug]);
    }

    /**
     * @return mixed the decoded `faq` column
     */
    private function faq(string $slug): mixed
    {
        $faq = $this->connection->fetchOne('SELECT faq::text FROM landing_pages WHERE slug = ?', [$slug]);
        self::assertIsString($faq);

        return json_decode($faq, true, flags: \JSON_THROW_ON_ERROR);
    }
}
