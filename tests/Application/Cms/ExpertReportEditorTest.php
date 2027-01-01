<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Factory\VenueFactory;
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
 * The Erfahrungsbericht screens (#22): create, the no-op save, the cover, the stale token, the
 * refusals on their fields, the delete with a good and a bad token, and the guards.
 */
final class ExpertReportEditorTest extends WebTestCase
{
    use AdminSession {
        setUp as private startAdminSession;
        tearDown as private endAdminSession;
    }
    use Factories;

    private const string LIST = '/admin/profi-empfehlungen';
    private const string NEW = self::LIST.'/neu';
    private const string UNKNOWN = '01890000-0000-7000-8000-000000000000';

    private string $upload;

    protected function setUp(): void
    {
        $this->startAdminSession();
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'report-cover-');
    }

    protected function tearDown(): void
    {
        @unlink($this->upload);
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        MediaFiles::removeDirectory($paths->mediaRoot().'/articles');
        MediaFiles::removeDirectory($paths->articleImageDirectory());
        $this->endAdminSession();
    }

    public function test_anonymous_is_sent_to_the_login(): void
    {
        foreach ([self::LIST, self::NEW, self::LIST.'/'.self::UNKNOWN] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('/admin/login', message: $url);
        }
        $this->client->request('POST', self::LIST.'/'.self::UNKNOWN.'/loeschen');
        self::assertResponseRedirects('/admin/login');
    }

    public function test_an_editor_creates_a_report_and_finds_it_live_in_the_list(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();

        $page = $this->client->followRedirect();
        self::assertSame('«Heiraten in der Moschti» gespeichert.', $page->filter('.toast')->text());
        self::assertSame('Moschti Stäfa', $page->filter('#expert-report-form a[href^="/admin/locations/"]')->text());
        self::assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $page->filter('#expert_report_videoUrl')->attr('value'));
        self::assertSame('Voll bis zum Schluss.', $page->filter('#expert_report_quote')->text());
        self::assertCount(1, $page->filter('a[href="/profi-empfehlungen/moschti"]'));

        $list = $this->client->request('GET', self::LIST);
        self::assertSame(
            [['DJ Junus Heiraten in der Moschti', 'Moschti Stäfa', 'Online '.(new \DateTimeImmutable(self::today()))->format('d.m.Y'), 'Ansehen']],
            $list->filter('#expert-report-list tbody tr')->each(static fn (Crawler $tr): array => array_map(static fn (int $cell): string => $tr->filter('td')->eq($cell)->text(), [0, 1, 2, 4])),
        );
        self::assertSame(self::LIST.'/'.$id, $list->filter('#expert-report-list a')->attr('href'));
        self::assertSame('Location-Empfehlungen', $list->filter('.sidebar__item[aria-current="page"] .sidebar__label')->text());
    }

    public function test_an_unchanged_save_writes_no_audit_row(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();

        $this->client->submit($this->form(self::LIST.'/'.$id));

        self::assertResponseRedirects(self::LIST.'/'.$id, 303);
        self::assertSame('Keine Änderungen an «Heiraten in der Moschti».', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(1, $this->auditRows());
    }

    public function test_a_cover_is_uploaded_shown_and_removed(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();

        $this->submitCover($id, TestImages::jpeg(800, 400));
        self::assertResponseRedirects(self::LIST.'/'.$id, 303);
        $basename = $this->connection->fetchOne("SELECT cover->>'basename' FROM expert_reports");
        self::assertIsString($basename);
        self::assertSame('/media/articles/'.$basename.'-360.jpg', $this->client->followRedirect()->filter('#expert-report-form img')->attr('src'));

        $form = $this->form(self::LIST.'/'.$id);
        $remove = $form['expert_report[removeCover]'];
        self::assertInstanceOf(ChoiceFormField::class, $remove);
        $remove->tick();
        $this->client->submit($form);
        self::assertResponseRedirects(self::LIST.'/'.$id, 303);
        self::assertNull($this->connection->fetchOne('SELECT cover FROM expert_reports'));
    }

    public function test_a_refused_cover_is_an_error_on_its_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();

        foreach ([
            'Bitte ein Foto als JPEG, PNG oder WebP hochladen.' => 'kein Bild',
            'Das Foto ist zu hoch' => TestImages::jpeg(100, 1000),
            'Das Foto lässt sich nicht lesen.' => TestImages::jpegWithScans(64, 48, 101),
        ] as $message => $bytes) {
            $crawler = $this->submitCover($id, $bytes);
            self::assertResponseStatusCodeSame(422, $message);
            self::assertStringContainsString($message, $crawler->filter('#expert_report_cover')->ancestors()->first()->text());
        }
        self::assertNull($this->connection->fetchOne('SELECT cover FROM expert_reports'));
    }

    public function test_a_stale_token_is_a_conflict_that_keeps_the_input(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();
        $form = $this->form(self::LIST.'/'.$id);
        $this->connection->executeStatement("UPDATE expert_reports SET h1 = 'Von jemand anderem', updated_at = updated_at + interval '5 seconds'");

        $crawler = $this->client->submit($form, ['expert_report[h1]' => 'Meine Überschrift']);

        self::assertResponseStatusCodeSame(409);
        self::assertSame('Meine Überschrift', $crawler->filter('#expert_report_h1')->attr('value'));
        self::assertSame(self::LIST.'/'.$id, $crawler->filter('.content-editor__stale a')->attr('href'));
        self::assertSame('Von jemand anderem', $this->connection->fetchOne('SELECT h1 FROM expert_reports'));
    }

    public function test_refused_values_are_errors_on_their_fields(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();

        foreach ([
            ['slug', 'Die Moschti', 'Nur Kleinbuchstaben, Ziffern und einzelne Bindestriche'],
            ['videoUrl', 'https://example.ch/film', 'Nur Links zu einem Video auf YouTube oder Vimeo.'],
            ['venueNumber', '999999999', 'Einen Eintrag mit dieser Nummer gibt es nicht.'],
            ['venueNumber', '12a', 'Bitte die Nummer eines Eintrags eingeben, nur Ziffern.'],
            ['venueNumber', "\xFF", 'Bitte'],
            ['venueNumber', '', 'Bitte die Nummer eines Eintrags eingeben.'],
            ['h1', '', 'Bitte eine Überschrift eingeben.'],
        ] as [$field, $value, $message]) {
            $crawler = $this->client->submit($this->form(self::LIST.'/'.$id), ["expert_report[{$field}]" => $value]);
            self::assertResponseStatusCodeSame(422, $field.': '.$value);
            self::assertStringContainsString($message, $crawler->filter('#expert_report_'.$field)->ancestors()->first()->text());
        }
        self::assertSame(1, $this->auditRows());
    }

    public function test_a_taken_slug_is_refused_on_its_field(): void
    {
        $this->logInAs(AdminRole::Editor);
        $this->create();
        $values = $this->values((string) $this->connection->fetchOne('SELECT id FROM authors'), (int) $this->connection->fetchOne('SELECT number FROM venues'));

        $crawler = $this->client->submit($this->form(self::NEW), $values);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Diesen Slug hat schon ein anderer Erfahrungsbericht.', $crawler->filter('#expert_report_slug')->ancestors()->first()->text());
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports'));
    }

    public function test_delete_with_a_good_token_removes_the_report_and_a_bad_token_keeps_it(): void
    {
        $this->logInAs(AdminRole::Editor);
        $id = $this->create();
        $delete = $this->client->request('GET', self::LIST.'/'.$id)->filter('form#expert-report-delete-form')->form();

        $this->client->submit($delete, ['_token' => 'falsch']);
        self::assertResponseRedirects(self::LIST.'/'.$id, 303);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports'));

        $this->client->submit($this->client->request('GET', self::LIST.'/'.$id)->filter('form#expert-report-delete-form')->form());
        self::assertResponseRedirects(self::LIST, 303);
        self::assertSame('«Heiraten in der Moschti» gelöscht.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM expert_reports'));
    }

    public function test_an_unknown_id_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        foreach ([['GET', ''], ['POST', ''], ['POST', '/loeschen']] as [$method, $suffix]) {
            $this->client->request($method, self::LIST.'/'.self::UNKNOWN.$suffix);
            self::assertResponseStatusCodeSame(404, $method.$suffix);
        }
    }

    public function test_a_saved_record_links_its_preview_and_a_new_one_does_not(): void
    {
        $this->logInAs(AdminRole::Editor);
        self::assertCount(0, $this->client->request('GET', self::NEW)->filter('a[href$="/vorschau"]'));

        $url = self::LIST.'/'.$this->create();

        $link = $this->client->request('GET', $url)->filter('a[href$="/vorschau"]');
        self::assertCount(1, $link);
        self::assertSame([$url.'/vorschau', 'Vorschau'], [$link->attr('href'), $link->text()]);
    }

    /**
     * Creates a venue, an author and the report through the forms, and answers the report's id.
     */
    private function create(): string
    {
        $venue = VenueFactory::createOne(['name' => 'Moschti Stäfa']);
        $form = $this->client->request('GET', '/admin/ratgeber/autoren/neu')->filter('form#author-form')->form();
        $this->client->submit($form, ['author[name]' => 'DJ Junus', 'author[slug]' => 'dj-junus', 'author[role]' => 'Hochzeits-DJ']);
        self::assertResponseStatusCodeSame(303);
        $author = substr((string) $this->client->getResponse()->headers->get('Location'), \strlen('/admin/ratgeber/autoren/'));

        $this->client->submit($this->form(self::NEW), $this->values($author, $venue->number()));
        self::assertResponseStatusCodeSame(303);

        return substr((string) $this->client->getResponse()->headers->get('Location'), \strlen(self::LIST.'/'));
    }

    /**
     * @return array<string, string>
     */
    private function values(string $author, int $venueNumber): array
    {
        return [
            'expert_report[h1]' => 'Heiraten in der Moschti',
            'expert_report[slug]' => 'moschti',
            'expert_report[body]' => "## Die Tanzfläche\n\nIn der Mitte.",
            'expert_report[quote]' => 'Voll bis zum Schluss.',
            'expert_report[videoUrl]' => 'https://youtu.be/dQw4w9WgXcQ',
            'expert_report[venueNumber]' => (string) $venueNumber,
            'expert_report[authorId]' => $author,
            'expert_report[publishedOn]' => self::today(),
        ];
    }

    private function submitCover(string $id, string $bytes): Crawler
    {
        file_put_contents($this->upload, $bytes);
        $form = $this->form(self::LIST.'/'.$id);
        $file = $form['expert_report[cover]'];
        self::assertInstanceOf(FileFormField::class, $file);
        $file->upload($this->upload);

        return $this->client->submit($form);
    }

    private function form(string $url): Form
    {
        return $this->client->request('GET', $url)->filter('form#expert-report-form')->form();
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type = 'expert_report'");
    }

    private static function today(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Zurich')))->format('Y-m-d');
    }
}
