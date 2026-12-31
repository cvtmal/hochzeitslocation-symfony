<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Factory\PortalVenueAccessFactory;
use App\Factory\VenueFactory;
use App\Portal\Entity\PortalUser;
use App\Tests\Application\Cms\SendsVenueMediaRequests;
use App\Tests\Support\Media\TestImages;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The card "Gastgeber-Foto" in /konto's editor (#96): staff's card and limits, plus the voter and the upload limiter.
 * What a refused file answers in full is `Cms\HostsPhotoTest`'s.
 */
final class HostsPhotoTest extends WebTestCase
{
    use Factories;
    use PortalSession {
        tearDown as private endPortalSession;
    }
    use SendsVenueMediaRequests;

    protected function tearDown(): void
    {
        $this->removeVenueMedia();
        $this->endPortalSession();
    }

    public function test_a_manager_uploads_and_removes_the_photo(): void
    {
        $venue = $this->location($this->logInAsManager());

        $this->uploadThroughForm($venue, $this->photoFile());

        self::assertResponseRedirects(self::url($venue).'#gastgeber', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertSame('Gastgeber-Foto gespeichert.', $crawler->filter('.toast')->text());
        self::assertCount(1, $crawler->filter('#location-form + #gastgeber .picture__img'));
        self::assertCount(0, $crawler->filter('form form'));
        self::assertTrue($this->hasPhoto($venue));

        $this->client->submit($crawler->filter('form[name="hosts_photo_remove"]')->form());

        self::assertResponseRedirects(self::url($venue).'#gastgeber', Response::HTTP_SEE_OTHER);
        self::assertSame('Gastgeber-Foto entfernt.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertFalse($this->hasPhoto($venue));
    }

    public function test_the_photo_limits_hold_here_too(): void
    {
        $venue = $this->location($this->logInAsManager());

        $crawler = $this->uploadThroughForm($venue, $this->photoFile(TestImages::uniformJpeg(100, 201, 10, 20, 30)));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Das Foto ist zu hoch', $crawler->filter('#hosts_photo_file_error')->text());
        self::assertFalse($this->hasPhoto($venue));
    }

    public function test_the_upload_limiter_refuses_with_a_form_error(): void
    {
        $manager = $this->logInAsManager();
        $venue = $this->location($manager);
        $limiter = self::getContainer()->get('limiter.portal_upload');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
        $limiter->create($manager->id())->consume(60);

        $crawler = $this->uploadThroughForm($venue, $this->photoFile());

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('sehr viele Fotos hochgeladen', $crawler->filter('#hosts_photo_file_error')->text());
        self::assertFalse($this->hasPhoto($venue));
    }

    public function test_a_wrong_csrf_token_removes_nothing(): void
    {
        $venue = $this->location($this->logInAsManager());
        $this->uploadThroughForm($venue, $this->photoFile());
        $this->client->followRedirect();

        $this->client->request('POST', self::url($venue).'/gastgeber-foto/entfernen', ['hosts_photo_remove' => ['_token' => 'falsch']]);

        self::assertStringContainsString('Das hat nicht geklappt', $this->client->followRedirect()->filter('.toast')->text());
        self::assertTrue($this->hasPhoto($venue));
    }

    public function test_another_manager_is_refused(): void
    {
        $venue = $this->location($this->createManager());
        $this->logInAsManager($this->createManager(attributes: ['email' => 'andere@example.com']));

        $this->client->request('POST', self::url($venue).'/gastgeber-foto', files: ['hosts_photo' => ['file' => $this->photoFile()]]);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->client->request('POST', self::url($venue).'/gastgeber-foto/entfernen');
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertFalse($this->hasPhoto($venue));
    }

    private function location(PortalUser $manager): Venue
    {
        $venue = VenueFactory::new()->withoutLocation()->create();
        PortalVenueAccessFactory::new()->active()->create(['user' => $manager, 'venue' => $venue]);

        return $venue;
    }

    private static function url(Venue $venue): string
    {
        return '/konto/locations/'.$venue->number();
    }

    private function uploadThroughForm(Venue $venue, UploadedFile $file): Crawler
    {
        $form = $this->client->request('GET', self::url($venue))->filter('form[name="hosts_photo"]')->form();

        return $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['hosts_photo' => ['file' => $file]]);
    }

    private function hasPhoto(Venue $venue): bool
    {
        return (bool) $this->connection->fetchOne('SELECT hosts_photo IS NOT NULL FROM venues WHERE id = ?', [$venue->id()]);
    }
}
