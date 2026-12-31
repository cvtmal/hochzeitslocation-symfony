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
use Symfony\Component\DomCrawler\Field\FileFormField;
use Zenstruck\Foundry\Test\Factories;

/**
 * The images screen of the guides (#24.6): the guard, the upload with the Markdown line to copy, and each refusal
 * on the file field.
 */
final class ArticleImagesTest extends WebTestCase
{
    use AdminSession {
        setUp as private startAdminSession;
        tearDown as private endAdminSession;
    }
    use Factories;

    private const string URL = '/admin/ratgeber/bilder';

    private MediaPaths $paths;
    private string $upload;

    protected function setUp(): void
    {
        $this->startAdminSession();
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        $this->paths = $paths;
        $this->upload = (string) tempnam(sys_get_temp_dir(), 'article-image-');
    }

    protected function tearDown(): void
    {
        @unlink($this->upload);
        MediaFiles::removeDirectory($this->paths->mediaRoot().'/articles');
        MediaFiles::removeDirectory($this->paths->articleImageDirectory());
        $this->endAdminSession();
    }

    public function test_anonymous_is_sent_to_the_login(): void
    {
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, self::URL);
            self::assertResponseRedirects('/admin/login', message: $method);
        }
    }

    public function test_an_upload_shows_its_markdown_line(): void
    {
        $this->logInAs(AdminRole::Editor);
        self::assertSame('Noch keine Bilder', $this->client->request('GET', self::URL)->filter('#article-images .empty__title, #article-images h3, #article-images p')->first()->text());

        $this->submit(TestImages::jpeg(800, 400));

        self::assertResponseRedirects(self::URL, 303);
        $page = $this->client->followRedirect();
        $basename = $this->connection->fetchOne('SELECT basename FROM article_images');
        self::assertIsString($basename);
        self::assertStringStartsWith('Bild hochgeladen.', $page->filter('.toast')->text());
        self::assertSame('![Beschreibung](bild:'.$basename.')', $page->filter('#article-images code')->text());
        self::assertSame('/media/articles/'.$basename.'-360.jpg', $page->filter('#article-images img')->attr('src'));
        self::assertSame('Hochzeitstipps', $page->filter('.sidebar__item[aria-current="page"] .sidebar__label')->text());
        self::assertFileExists($this->paths->articleImageDirectory().'/'.$basename.'-640.jpg');
    }

    public function test_the_guide_screens_link_to_the_images(): void
    {
        $this->logInAs(AdminRole::Editor);

        foreach (['/admin/ratgeber', '/admin/ratgeber/neu'] as $url) {
            self::assertCount(1, $this->client->request('GET', $url)->filter('main a[href="'.self::URL.'"], .topbar a[href="'.self::URL.'"]'), $url);
        }
    }

    public function test_a_refused_file_is_an_error_on_the_field_and_stores_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);

        foreach ([
            'Bitte ein Foto als JPEG, PNG oder WebP hochladen.' => 'kein Bild',
            'Das Foto ist zu hoch' => TestImages::jpeg(100, 1000),
            'Das Foto lässt sich nicht lesen.' => TestImages::jpegWithScans(64, 48, 101),
        ] as $message => $bytes) {
            $crawler = $this->submit($bytes);
            self::assertResponseStatusCodeSame(422, $message);
            self::assertStringContainsString($message, $crawler->filter('#article-image-form')->text());
        }

        $crawler = $this->client->submit($this->client->request('GET', self::URL)->filter('form#article-image-form')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Bitte ein Foto wählen.', $crawler->filter('#article-image-form')->text());

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM article_images'));
    }

    private function submit(string $bytes): Crawler
    {
        file_put_contents($this->upload, $bytes);
        $form = $this->client->request('GET', self::URL)->filter('form#article-image-form')->form();
        $file = $form['article_image[file]'];
        self::assertInstanceOf(FileFormField::class, $file);
        $file->upload($this->upload);

        return $this->client->submit($form);
    }
}
