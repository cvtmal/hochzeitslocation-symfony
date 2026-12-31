<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Media\MediaPaths;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Zenstruck\Foundry\Test\Factories;

/**
 * The author screens of #80: the list, a new author, the no-op save, the photo (upload with variants, removal),
 * the handler's refusals on their fields (link, taken slug), the stale token and the guards.
 */
final class AuthorEditorTest extends WebTestCase
{
    use AdminSession {
        setUp as private startAdminSession;
        tearDown as private endAdminSession;
    }
    use Factories;

    private const string NEW = '/admin/ratgeber/autoren/neu';

    private MediaPaths $paths;
    private string $upload;

    protected function setUp(): void
    {
        $this->startAdminSession();
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        $this->paths = $paths;
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'author-upload-');
    }

    protected function tearDown(): void
    {
        @unlink($this->upload);
        MediaFiles::removeDirectory($this->paths->mediaRoot().'/authors');
        MediaFiles::removeDirectory($this->paths->authorPhotoDirectory());
        $this->endAdminSession();
    }

    public function test_anonymous_is_sent_to_the_login(): void
    {
        foreach (['/admin/ratgeber/autoren', self::NEW, '/admin/ratgeber/autoren/01890000-0000-7000-8000-000000000000'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/admin/login', message: $url);
        }
    }

    public function test_an_editor_creates_an_author_and_finds_it_in_the_list(): void
    {
        $this->logInAs(AdminRole::Editor);

        $id = $this->create();

        $crawler = $this->client->followRedirect();
        self::assertSame('«Anna Muster» gespeichert.', $crawler->filter('.toast')->text());
        self::assertSame('Anna Muster', $crawler->filter('.record-header h1')->text());
        self::assertSame(
            ['anna-muster', 'Anna Muster', 'Hochzeitsplanerin', 'Plant seit **zehn Jahren** Hochzeiten.', 'https://example.ch/anna', 'https://www.instagram.com/anna.muster'],
            array_values((array) $this->connection->fetchAssociative('SELECT slug, name, role, bio, link_url, instagram FROM authors WHERE id = ?', [$id])),
        );
        self::assertSame(1, $this->auditRows());

        $list = $this->client->request('GET', '/admin/ratgeber/autoren');
        self::assertResponseIsSuccessful();
        self::assertSame(
            [['Anna Muster', 'anna-muster', 'Hochzeitsplanerin', '0', '0']],
            $list->filter('#author-list tbody tr')->each(static fn (Crawler $row): array => $row->filter('td')->each(static fn (Crawler $cell): string => $cell->text())),
        );
        self::assertSame('/admin/ratgeber/autoren/'.$id, $list->filter('#author-list a')->attr('href'));
    }

    public function test_an_unchanged_save_writes_no_audit_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();

        $this->client->submit($this->form('/admin/ratgeber/autoren/'.$id));

        self::assertResponseRedirects('/admin/ratgeber/autoren/'.$id, 303);
        self::assertSame('Keine Änderungen an «Anna Muster».', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(1, $this->auditRows());
    }

    public function test_a_photo_upload_creates_the_variants_and_remove_photo_clears_it(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();
        file_put_contents($this->upload, TestImages::jpeg(800, 400));

        $form = $this->form('/admin/ratgeber/autoren/'.$id);
        $photo = $form['author[photo]'];
        self::assertInstanceOf(FileFormField::class, $photo);
        $photo->upload($this->upload);
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/ratgeber/autoren/'.$id, 303);
        $basename = $this->connection->fetchOne("SELECT photo->>'basename' FROM authors WHERE id = ?", [$id]);
        self::assertIsString($basename);
        self::assertSame('jpg', $this->connection->fetchOne('SELECT photo_extension FROM authors WHERE id = ?', [$id]));
        self::assertFileExists($this->paths->authorPhotoOriginal($basename, 'jpg'));
        self::assertFileExists($this->paths->authorPhotoDirectory().'/'.$basename.'-360.jpg');
        self::assertFileExists($this->paths->authorPhotoDirectory().'/'.$basename.'-640.jpg');
        $page = $this->client->followRedirect();
        self::assertSame('/media/authors/'.$basename.'-360.jpg', $page->filter('#author-form img')->attr('src'));

        $form = $page->filter('form#author-form')->form();
        $remove = $form['author[removePhoto]'];
        self::assertInstanceOf(ChoiceFormField::class, $remove);
        $remove->tick();
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/ratgeber/autoren/'.$id, 303);
        self::assertSame([null, null], array_values((array) $this->connection->fetchAssociative('SELECT photo, photo_extension FROM authors WHERE id = ?', [$id])));
        self::assertCount(0, $this->client->followRedirect()->filter('#author-form img'));
        self::assertSame(3, $this->auditRows());
    }

    public function test_an_address_that_is_no_instagram_profile_is_refused_on_its_field(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->submit($this->form(self::NEW), $this->values(['author[instagram]' => 'https://www.instagram.com/p/Cabc123/']));

        self::assertResponseStatusCodeSame(422);
        self::assertSame('true', $crawler->filter('#author_instagram')->attr('aria-invalid'));
        self::assertSame(0, $this->auditRows());
    }

    public function test_a_javascript_link_is_refused_on_its_field(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->submit($this->form(self::NEW), $this->values(['author[linkUrl]' => 'javascript:alert(1)']));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Bitte eine Adresse mit http:// oder https:// eingeben.', $crawler->filter('#author_linkUrl')->ancestors()->first()->text());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors'));
        self::assertSame(0, $this->auditRows());
    }

    public function test_a_taken_slug_is_refused_on_its_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->create();

        $crawler = $this->client->submit($this->form(self::NEW), $this->values(['author[name]' => 'Anna Andere']));

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Diesen Slug hat schon eine andere Autor:in.', $crawler->filter('#author_slug')->ancestors()->first()->text());
        self::assertSame('Anna Andere', $crawler->filter('#author_name')->attr('value'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM authors'));
    }

    public function test_a_stale_token_is_a_conflict_that_keeps_the_input(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();
        $form = $this->form('/admin/ratgeber/autoren/'.$id);
        $this->connection->executeStatement("UPDATE authors SET name = 'Von jemand anderem', updated_at = updated_at + interval '5 seconds' WHERE id = ?", [$id]);

        $crawler = $this->client->submit($form, ['author[name]' => 'Mein Name']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('Mein Name', $crawler->filter('#author_name')->attr('value'));
        self::assertSame('/admin/ratgeber/autoren/'.$id, $crawler->filter('.content-editor__stale a')->attr('href'));
        self::assertSame('Von jemand anderem', $this->connection->fetchOne('SELECT name FROM authors WHERE id = ?', [$id]));
    }

    public function test_an_unknown_id_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->client->request('GET', '/admin/ratgeber/autoren/01890000-0000-7000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('POST', '/admin/ratgeber/autoren/01890000-0000-7000-8000-000000000000');
        self::assertResponseStatusCodeSame(404);
    }

    /**
     * Creates Anna Muster through the form and answers her id.
     */
    private function create(): string
    {
        $this->client->submit($this->form(self::NEW), $this->values());
        self::assertResponseStatusCodeSame(303);
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/admin/ratgeber/autoren/[0-9a-f-]{36}$#', $location);

        return substr($location, \strlen('/admin/ratgeber/autoren/'));
    }

    /**
     * @param array<string, string> $overrides
     *
     * @return array<string, string>
     */
    private function values(array $overrides = []): array
    {
        return [
            'author[name]' => 'Anna Muster',
            'author[slug]' => 'anna-muster',
            'author[role]' => 'Hochzeitsplanerin',
            'author[bio]' => 'Plant seit **zehn Jahren** Hochzeiten.',
            'author[linkUrl]' => 'https://example.ch/anna',
            'author[instagram]' => '@anna.muster',
            ...$overrides,
        ];
    }

    private function form(string $url): Form
    {
        return $this->client->request('GET', $url)->filter('form#author-form')->form();
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type = 'author'");
    }
}
