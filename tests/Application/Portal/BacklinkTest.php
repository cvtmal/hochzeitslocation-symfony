<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Media\MediaPaths;
use App\Tests\Support\Media\MediaFiles;
use App\Tests\Support\Media\TestImages;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\UriSigner;

/**
 * #84: `GET /backlink` and `POST /backlink/einreichen`. The client shares the test's connection (no reboot), so the
 * stored row is visible here and rolled back afterwards; the logo files are removed in tearDown. The limiter's pool is
 * cleared per test, and a browser's `Sec-Fetch-Site` header is sent with every POST.
 */
final class BacklinkTest extends WebTestCase
{
    private const string PAGE = '/backlink';
    private const string PATH = '/backlink/einreichen';

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    /** @var list<string> */
    private array $files = [];

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $pool = self::getContainer()->get('cache.portal_partner_submit');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        $paths = self::getContainer()->get(MediaPaths::class);
        self::assertInstanceOf(MediaPaths::class, $paths);
        MediaFiles::removeDirectory($paths->mediaRoot().'/partners');
        MediaFiles::removeDirectory($paths->partnerLogoDirectory());
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_the_page_is_public_with_four_badge_downloads_and_the_form_but_no_embed_code(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        self::assertTrue($response->headers->hasCacheControlDirective('public'));
        self::assertTrue($response->headers->hasCacheControlDirective('s-maxage'));
        self::assertFalse($response->headers->has('Set-Cookie'));
        self::assertSame(
            ['/badge/hochzeitslocation-hell.svg', '/badge/hochzeitslocation-hell.png', '/badge/hochzeitslocation-dunkel.svg', '/badge/hochzeitslocation-dunkel.png'],
            $crawler->filter('#badge a[download]')->each(static fn (Crawler $link): ?string => $link->attr('href')),
        );
        $form = $crawler->filter('#eintragen form');
        self::assertSame(self::PATH.'#eintragen', $form->attr('action'));
        self::assertSame('multipart/form-data', $form->attr('enctype'));
        self::assertSame('csrf-token', $form->filter('input[name="partner_submission[_token]"]')->attr('value'));
        self::assertSame('/datenschutz', $form->filter('.inquiry-form__privacy a')->attr('href'));
        self::assertSame('http://localhost'.self::PAGE, $crawler->filter('link[rel="canonical"]')->attr('href'));
        self::assertSelectorNotExists('textarea');
    }

    public function test_a_valid_submission_is_stored_and_the_signed_confirmation_shows_the_three_codes(): void
    {
        $this->post();

        self::assertResponseStatusCodeSame(303);
        $this->assertPrivate();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('http://localhost'.self::PAGE.'?', $location);
        self::assertStringContainsString('gesendet=1', $location);
        self::assertStringContainsString('_hash=', $location);
        self::assertStringEndsWith('#eintragen', $location);

        $rows = $this->connection->fetchAllAssociative('SELECT name, website, email, category, status FROM partner_submissions');
        self::assertSame([['name' => 'Studio Licht', 'website' => 'https://studio-licht.ch', 'email' => 'info@studio-licht.ch', 'category' => 'fotograf', 'status' => 'submitted']], $rows);

        $crawler = $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#eintragen form');
        self::assertSelectorTextContains('#eintragen h3', 'Danke');
        $codes = $crawler->filter('#eintragen textarea[readonly]')->each(static fn (Crawler $code): string => $code->text());
        self::assertCount(3, $codes);
        self::assertStringContainsString('hochzeitslocation-hell.svg', $codes[0]);
        self::assertStringContainsString('hochzeitslocation-dunkel.svg', $codes[1]);
        self::assertStringEndsWith('>hochzeitslocation.ch</a>', $codes[2]);
        self::assertStringContainsString('&lt;a href=', (string) $this->client->getResponse()->getContent());
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));
    }

    public function test_an_svg_logo_is_refused_on_its_field_and_nothing_is_stored(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="200"><rect width="800" height="200"/></svg>';

        $crawler = $this->post([], $this->upload($svg, 'logo.svg', 'image/svg+xml'));

        self::assertResponseStatusCodeSame(422);
        $this->assertPrivate();
        self::assertStringContainsString('kein SVG', $crawler->filter('#partner_submission_logo_error')->text());
        self::assertSame('true', $crawler->filter('#partner_submission_logo')->attr('aria-invalid'));
        self::assertSelectorTextContains('#eintragen [role="alert"]', 'Bitte prüfe deine Angaben.');
        self::assertSame('Studio Licht', $crawler->filter('#partner_submission_name')->attr('value'));
        self::assertSame(0, $this->storedRows());
    }

    public function test_the_honeypot_gets_the_confirmation_and_nothing_is_stored(): void
    {
        $this->post(['website' => 'https://spam.example']);

        self::assertResponseStatusCodeSame(303);
        $this->assertPrivate();
        self::assertStringContainsString('gesendet=1', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(0, $this->storedRows());
    }

    public function test_the_sixth_valid_submission_within_an_hour_is_rate_limited(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->post(['name' => 'Partner '.$i]);
            self::assertResponseStatusCodeSame(303);
        }

        $crawler = $this->post(['name' => 'Sechster']);

        self::assertResponseStatusCodeSame(429);
        $this->assertPrivate();
        self::assertMatchesRegularExpression('/^\d+$/', (string) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertSelectorTextContains('#eintragen [role="alert"]', 'mehrere Einträge');
        self::assertSame('Sechster', $crawler->filter('#partner_submission_name')->attr('value'));
        self::assertSame(5, $this->storedRows());
    }

    public function test_a_cross_site_post_is_refused(): void
    {
        $this->post([], null, ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->storedRows());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function flagsThatAreNotOurs(): iterable
    {
        yield 'unsigned' => ['unsigned'];
        yield 'tampered' => ['tampered'];
    }

    #[DataProvider('flagsThatAreNotOurs')]
    public function test_a_flag_we_did_not_sign_shows_the_form_and_no_code(string $case): void
    {
        $url = 'unsigned' === $case ? self::PAGE.'?gesendet=1' : $this->signed(self::PAGE.'?gesendet=1').'x';

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#eintragen form');
        self::assertSelectorNotExists('textarea');
    }

    public function test_get_on_the_post_route_is_not_allowed(): void
    {
        $this->client->request('GET', self::PATH);

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * @param array<string, string> $overrides
     * @param array<string, string> $server
     */
    private function post(array $overrides = [], ?UploadedFile $logo = null, array $server = []): Crawler
    {
        $fields = ['partner_submission' => [
            'name' => 'Studio Licht',
            'site' => 'studio-licht.ch',
            'email' => 'info@studio-licht.ch',
            'category' => 'service:fotograf',
            'region' => 'zuerich',
            'website' => '',
            '_token' => 'csrf-token',
            ...$overrides,
        ]];
        $files = ['partner_submission' => ['logo' => $logo ?? $this->upload(TestImages::transparentPng(400, 120), 'logo.png', 'image/png')]];

        return $this->client->request('POST', self::PATH, $fields, $files, $server + ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    private function upload(string $bytes, string $name, string $clientMime): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'partner-upload-');
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return new UploadedFile($path, $name, $clientMime, null, true);
    }

    private function storedRows(): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM partner_submissions');
    }

    private function signed(string $path): string
    {
        $signer = self::getContainer()->get('uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);

        return $signer->sign('http://localhost'.$path);
    }

    private function assertPrivate(): void
    {
        $response = $this->client->getResponse();
        self::assertSame('no-store, private', $response->headers->get('Cache-Control'));
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        self::assertSame([], $response->headers->getCookies());
    }
}
