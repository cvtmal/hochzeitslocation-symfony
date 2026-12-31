<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\SubmissionFactory;
use App\Factory\VenueFactory;
use App\Factory\VenuePhotoFactory;
use App\Portal\Entity\PortalUser;
use App\Tests\Application\Cms\SendsVenueMediaRequests;
use App\Tests\Support\Media\TestImages;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\Command\AddVenuePhoto;
use App\Venues\Entity\Venue;
use App\Venues\ValueObject\VenueStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The Fotos screen of the entry flow (#101): the island, the form for a browser without JavaScript, and the two buttons
 * of the flow around them. The form keeps the API's limits.
 */
final class EntryPhotosTest extends WebTestCase
{
    use Factories;
    use PortalSession {
        tearDown as private endPortalSession;
    }
    use SendsVenueMediaRequests;

    private const string RATE_LIMITED = 'Du hast in der letzten Stunde sehr viele Fotos hochgeladen. Bitte versuche es später noch einmal.';

    protected function tearDown(): void
    {
        $this->removeVenueMedia();
        $this->endPortalSession();
    }

    public function test_the_screen_mounts_the_island_without_rooms(): void
    {
        $venue = $this->location($this->logInAsManager());

        $page = $this->open($venue);

        self::assertSame('Füge ein paar Fotos hinzu', $page->filter('h1')->text());
        $props = $this->props($page);
        self::assertIsArray($props['endpoints']);
        self::assertSame(['upload', 'order', 'alt', 'remove'], array_keys($props['endpoints']));
        self::assertSame([], $props['rooms']);
        self::assertSame($this->url($venue), $props['reloadUrl']);
        self::assertCount(1, $page->filter('noscript form[name="photo_upload"]'));
        self::assertCount(0, $page->filter('#entry-form [data-island]'), 'the island stands outside the form');
        self::assertStringContainsString('nur das erste Foto', $page->filter('.package-notice')->text());
    }

    public function test_both_buttons_need_no_photo_and_remember_the_screen(): void
    {
        $venue = $this->location($this->logInAsManager());
        $flow = '/konto/locations/'.$venue->number().'/eintragen';

        $this->client->submit($this->open($venue)->selectButton('Speichern & beenden')->form());
        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        $this->client->request('GET', $flow);
        self::assertResponseRedirects($flow.'/fotos');

        $this->client->submit($this->open($venue)->selectButton('Weiter')->form());
        self::assertResponseRedirects($flow.'/stil', Response::HTTP_SEE_OTHER);
        $this->client->request('GET', $flow);
        self::assertResponseRedirects($flow.'/stil');
    }

    public function test_the_form_without_javascript_adds_a_photo_and_stays_on_the_screen(): void
    {
        $venue = $this->location($this->logInAsManager());

        $this->uploadThroughForm($venue, $this->photoFile());

        self::assertResponseRedirects($this->url($venue), Response::HTTP_SEE_OTHER);
        $rows = $this->connection->fetchAllAssociative('SELECT room_id FROM venue_photos WHERE venue_id = ?', [$venue->id()]);
        self::assertSame([['room_id' => null]], $rows);
        self::assertSame('1 Foto', $this->client->followRedirect()->filter('noscript p.muted')->text());
    }

    public function test_a_bad_file_is_refused_at_the_field(): void
    {
        $venue = $this->location($this->logInAsManager());

        $page = $this->uploadThroughForm($venue, $this->photoFile('%PDF-1.7 kein Foto', 'foto.jpg', 'image/jpeg'));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('Bitte ein Foto als JPEG, PNG oder WebP hochladen.', $page->filter('#photo_upload_file_error')->text());
        self::assertCount(1, $page->filter('#entry-form'));
        self::assertSame(0, $this->photoCount($venue));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedFiles(): iterable
    {
        yield 'a crafted file name' => ['%PDF-1.7 kein Foto', "foto\xFF.jpg", 'Bitte ein Foto als JPEG, PNG oder WebP hochladen.'];
        yield 'above the portrait limit' => [TestImages::uniformJpeg(100, 201, 10, 20, 30), 'foto.jpg', 'Das Foto ist zu hoch'];
        yield 'too many scans' => [TestImages::jpegWithScans(400, 300, 101), 'foto.jpg', 'Das Foto lässt sich nicht lesen'];
    }

    #[DataProvider('refusedFiles')]
    public function test_a_file_the_api_refuses_is_a_field_error(string $bytes, string $name, string $message): void
    {
        $venue = $this->location($this->logInAsManager());

        $page = $this->uploadThroughForm($venue, $this->photoFile($bytes, $name));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString($message, $page->filter('#photo_upload_file_error')->text());
        self::assertSame(0, $this->photoCount($venue));
    }

    public function test_the_thirty_first_photo_is_refused(): void
    {
        $venue = $this->location($this->logInAsManager());
        for ($position = 1; $position <= AddVenuePhoto::MAX_PHOTOS; ++$position) {
            VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position]);
        }

        $page = $this->uploadThroughForm($venue, $this->photoFile());

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertNotSame('', $page->filter('#photo_upload_file_error')->text());
        self::assertSame(AddVenuePhoto::MAX_PHOTOS, $this->photoCount($venue));
    }

    public function test_the_upload_limiter_refuses_with_a_form_error(): void
    {
        $manager = $this->logInAsManager();
        $venue = $this->location($manager);
        $this->limiter()->create($manager->id())->consume(60);

        $page = $this->uploadThroughForm($venue, $this->photoFile());

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame(self::RATE_LIMITED, $page->filter('#photo_upload_file_error')->text());
        self::assertSame(0, $this->photoCount($venue));
    }

    public function test_a_body_php_dropped_is_an_error_of_the_upload_form(): void
    {
        $venue = $this->location($this->logInAsManager());

        $page = $this->client->request('POST', $this->url($venue), server: ['CONTENT_LENGTH' => '999999999999']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertGreaterThan(0, $page->filter('noscript form .field__error, noscript form [role="alert"]')->count());
        self::assertCount(0, $page->filter('#entry-form .field__error, #entry-form [role="alert"]'));
    }

    public function test_a_photo_moved_to_the_front_is_first_after_a_reload(): void
    {
        $venue = $this->location($this->logInAsManager());
        $ids = [];
        foreach ([1, 2, 3] as $position) {
            $ids[] = VenuePhotoFactory::createOne(['venue' => $venue, 'position' => $position])->id();
        }
        $order = [$ids[2], $ids[0], $ids[1]];

        $page = $this->open($venue);
        self::assertSame($ids, $this->photoIds($page));
        $endpoints = $this->props($page)['endpoints'];
        self::assertIsArray($endpoints);
        self::assertIsString($endpoints['order']);
        $this->json('PUT', $endpoints['order'], ['roomId' => null, 'ids' => $order], (string) $page->filter('meta[name="csrf-token"]')->attr('content'));
        self::assertResponseIsSuccessful();

        self::assertSame($order, $this->photoIds($this->open($venue)));
    }

    private function location(PortalUser $manager): Venue
    {
        $venue = VenueFactory::new()->withoutLocation()->create(['status' => VenueStatus::Unpublished]);
        SubmissionFactory::createOne(['venue' => $venue]);
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);

        return $venue;
    }

    private function open(Venue $venue): Crawler
    {
        $page = $this->client->request('GET', $this->url($venue));
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function uploadThroughForm(Venue $venue, UploadedFile $file): Crawler
    {
        $form = $this->open($venue)->filter('noscript form[name="photo_upload"]')->form();

        // The crawler's own upload takes a path and no client name, so the file goes in as PHP would hand it over.
        return $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['photo_upload' => ['file' => $file]]);
    }

    /**
     * @return array<string, mixed>
     */
    private function props(Crawler $page): array
    {
        $props = json_decode((string) $page->filter('[data-island="photo-manager"]')->attr('data-props'), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($props);

        /* @var array<string, mixed> $props */
        return $props;
    }

    /**
     * @return array<mixed>
     */
    private function photoIds(Crawler $page): array
    {
        $photos = $this->props($page)['photos'];
        self::assertIsArray($photos);

        return array_column($photos, 'id');
    }

    private function photoCount(Venue $venue): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM venue_photos WHERE venue_id = ?', [$venue->id()]);
    }

    private function limiter(): RateLimiterFactoryInterface
    {
        $limiter = self::getContainer()->get('limiter.portal_upload');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);

        return $limiter;
    }

    private function url(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number().'/eintragen/fotos';
    }
}
