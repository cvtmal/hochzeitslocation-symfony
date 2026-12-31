<?php

declare(strict_types=1);

namespace App\Tests\Application\Cms;

use App\Admin\ValueObject\AdminRole;
use App\Cms\VenuePhotoUpload;
use App\Factory\VenueFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Media\TestImages;
use App\Venues\Entity\Venue;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;

/**
 * The card "Gastgeber-Foto" in the venue editor (#96): upload, replace and remove, each POST → 303 → the card.
 */
final class HostsPhotoTest extends WebTestCase
{
    use AdminSession {
        tearDown as private endAdminSession;
    }
    use Factories;
    use SendsVenueMediaRequests;

    protected function tearDown(): void
    {
        $this->removeVenueMedia();
        $this->endAdminSession();
    }

    public function test_the_card_follows_the_contact_card_and_is_in_no_other_form(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->client->request('GET', self::url(self::venue()));

        self::assertCount(1, $crawler->filter('#kontakt + #gastgeber'));
        self::assertCount(0, $crawler->filter('form #gastgeber, form form'));
        self::assertCount(0, $crawler->filter('#gastgeber .picture, form[name="hosts_photo_remove"]'), 'nothing to show or remove yet');
        $field = $crawler->filter('#hosts_photo_file');
        self::assertSame((string) VenuePhotoUpload::MAX_BYTES, $field->attr('data-max-bytes'));
        self::assertSame('Das Foto ist zu gross, höchstens 10 MB.', $field->attr('data-max-message'));
    }

    public function test_an_upload_is_stored_and_shown_and_a_second_one_replaces_it(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue();

        $this->uploadThroughForm($venue, $this->photoFile());

        self::assertResponseRedirects(self::url($venue).'#gastgeber', Response::HTTP_SEE_OTHER);
        $crawler = $this->client->followRedirect();
        self::assertSame('Gastgeber-Foto gespeichert.', $crawler->filter('.toast')->text());
        $first = $this->photoId($venue);
        self::assertNotNull($first);
        self::assertStringContainsString($first, (string) $crawler->filter('#gastgeber .picture__img')->attr('src'));

        $this->uploadThroughForm($venue, $this->photoFile());

        self::assertResponseRedirects(self::url($venue).'#gastgeber', Response::HTTP_SEE_OTHER);
        self::assertNotSame($first, $this->photoId($venue));
        self::assertSame(2, $this->auditRows($venue));
    }

    /**
     * @return iterable<string, array{\Closure(): string, string, string}>
     */
    public static function refusedFiles(): iterable
    {
        yield 'another type' => [static fn (): string => '%PDF-1.7 kein Foto', 'foto.jpg', 'Bitte ein Foto als JPEG, PNG oder WebP hochladen.'];
        yield 'a crafted file name' => [static fn (): string => '%PDF-1.7 kein Foto', "foto\xFF.jpg", 'Bitte ein Foto als JPEG, PNG oder WebP hochladen.'];
        yield 'more than 10 MB' => [static fn (): string => TestImages::uniformJpeg(40, 30, 1, 2, 3).str_repeat(' ', VenuePhotoUpload::MAX_BYTES), 'foto.jpg', 'Das Foto ist zu gross, höchstens 10 MB.'];
        yield 'too tall' => [static fn (): string => TestImages::uniformJpeg(100, 201, 10, 20, 30), 'foto.jpg', 'Das Foto ist zu hoch'];
        yield 'too many scans' => [static fn (): string => TestImages::jpegWithScans(400, 300, 101), 'foto.jpg', 'Das Foto lässt sich nicht lesen'];
    }

    /**
     * @param \Closure(): string $bytes
     */
    #[DataProvider('refusedFiles')]
    public function test_a_refused_file_is_a_422_with_the_reason_at_the_field(\Closure $bytes, string $name, string $message): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue();

        $crawler = $this->uploadThroughForm($venue, $this->photoFile($bytes(), $name));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString($message, $crawler->filter('#hosts_photo_file_error')->text());
        self::assertCount(1, $crawler->filter('#kontakt'), 'the whole editor is there again');
        self::assertNull($this->photoId($venue));
        self::assertSame(0, $this->auditRows($venue));
    }

    public function test_no_file_is_a_422(): void
    {
        $this->logInAs(AdminRole::Editor);

        $crawler = $this->uploadThroughForm(self::venue(), null);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('Bitte ein Foto wählen.', $crawler->filter('#hosts_photo_file_error')->text());
    }

    public function test_a_wrong_csrf_token_stores_nothing(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue();

        $this->client->request('POST', self::url($venue).'/gastgeber-foto', ['hosts_photo' => ['_token' => 'falsch']], ['hosts_photo' => ['file' => $this->photoFile()]]);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertNull($this->photoId($venue));
    }

    public function test_the_photo_is_removed_only_with_a_valid_token(): void
    {
        $this->logInAs(AdminRole::Editor);
        $venue = self::venue();
        $this->uploadThroughForm($venue, $this->photoFile());
        $crawler = $this->client->followRedirect();

        $this->client->request('POST', self::url($venue).'/gastgeber-foto/entfernen', ['hosts_photo_remove' => ['_token' => 'falsch']]);

        self::assertResponseRedirects(self::url($venue).'#gastgeber', Response::HTTP_SEE_OTHER);
        self::assertStringContainsString('Das hat nicht geklappt', $this->client->followRedirect()->filter('.toast')->text());
        self::assertNotNull($this->photoId($venue));

        $this->client->submit($crawler->filter('form[name="hosts_photo_remove"]')->form());

        self::assertResponseRedirects(self::url($venue).'#gastgeber', Response::HTTP_SEE_OTHER);
        self::assertSame('Gastgeber-Foto entfernt.', $this->client->followRedirect()->filter('.toast')->text());
        self::assertNull($this->photoId($venue));
    }

    public function test_an_unknown_venue_is_a_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        foreach (['/gastgeber-foto', '/gastgeber-foto/entfernen'] as $path) {
            $this->client->request('POST', '/admin/locations/99999999'.$path);
            self::assertResponseStatusCodeSame(Response::HTTP_NOT_FOUND, $path);
        }
    }

    private static function venue(): Venue
    {
        return VenueFactory::new()->withoutLocation()->create();
    }

    private static function url(Venue $venue): string
    {
        return '/admin/locations/'.$venue->number();
    }

    private function uploadThroughForm(Venue $venue, ?UploadedFile $file): Crawler
    {
        $form = $this->client->request('GET', self::url($venue))->filter('form[name="hosts_photo"]')->form();

        // The crawler's own upload takes a path and no client name, so the file goes in as PHP would hand it over.
        return $this->client->request('POST', $form->getUri(), $form->getPhpValues(), ['hosts_photo' => ['file' => $file]]);
    }

    private function photoId(Venue $venue): ?string
    {
        $id = $this->connection->fetchOne("SELECT hosts_photo->>'id' FROM venues WHERE id = ?", [$venue->id()]);

        return \is_string($id) ? $id : null;
    }

    private function auditRows(Venue $venue): int
    {
        return (int) $this->connection->fetchOne("SELECT COUNT(*) FROM admin_audit_log WHERE subject_type = 'venue' AND subject_id = ?", [(string) $venue->number()]);
    }
}
