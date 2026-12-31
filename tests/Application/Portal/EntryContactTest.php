<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Portal\Command\CreateOwnLocation;
use App\Portal\Entity\PortalUser;
use App\Tests\Application\Cms\SendsVenueMediaRequests;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Media\TestImages;
use App\Tests\Support\Portal\PortalSession;
use App\Venues\ValueObject\VenueKind;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * The screen «Gastgeber und Kontakt» (#104): the prefilled address, and the hosts' photo in the same form as the fields.
 */
final class EntryContactTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use PortalSession {
        tearDown as private endPortalSession;
    }
    use SendsVenueMediaRequests;

    private const string NEXT = 'Weiter';
    private const string LEAVE = 'Speichern & beenden';
    private const string UPLOAD = 'Foto hinzufügen';
    private const array FIELDS = [
        'salutation' => 'ms',
        'contactPerson' => 'Anna Muster',
        'inquiryEmail' => 'feste@example.com',
        'phone' => '044 123 45 67',
        'website' => 'seehaus.example',
    ];
    private const array STORED = [
        'contact_salutation' => 'ms',
        'contact_person' => 'Anna Muster',
        'inquiry_email' => 'feste@example.com',
        'phone' => '+41441234567',
        'website' => 'https://seehaus.example',
    ];

    protected function tearDown(): void
    {
        $this->removeVenueMedia();
        $this->endPortalSession();
    }

    public function test_kontakt_is_prefilled_with_the_account_email(): void
    {
        $manager = $this->logInAsManager();

        $page = $this->open($this->location($manager));

        self::assertSame($manager->email(), $page->filter('input[name="entry[inquiryEmail]"]')->attr('value'));
        self::assertNull($this->stored()['inquiry_email'], 'opening the page saves nothing');
        self::assertStringContainsString('Ansprechperson nicht', $page->filter('.package-notice')->text());
    }

    public function test_a_mistyped_phone_is_named_above_the_form(): void
    {
        $page = $this->press($this->open($this->location($this->logInAsManager())), self::NEXT, ['phone' => '12'] + self::FIELDS);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertSame('Bitte prüfe die markierten Felder.', $page->filter('.form-error')->text());
        self::assertCount(1, $page->filter('#entry_phone_error'));
    }

    public function test_a_kept_prefill_is_stored(): void
    {
        $manager = $this->logInAsManager();

        $this->press($this->open($this->location($manager)), self::NEXT);

        self::assertSame($manager->email(), $this->stored()['inquiry_email']);
    }

    public function test_an_existing_address_is_not_rewritten(): void
    {
        $url = $this->location($this->logInAsManager());
        $this->connection->executeStatement("UPDATE venues SET inquiry_email = 'da@example.com'");
        $audit = $this->auditRows();

        $page = $this->open($url);
        self::assertSame('da@example.com', $page->filter('input[name="entry[inquiryEmail]"]')->attr('value'));
        $this->press($page, self::NEXT);

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame('da@example.com', $this->stored()['inquiry_email']);
        self::assertSame($audit, $this->auditRows());
    }

    public function test_the_five_fields_are_stored_and_instagram_stays(): void
    {
        $url = $this->location($this->logInAsManager());
        $this->connection->executeStatement("UPDATE venues SET instagram = 'https://www.instagram.com/seehaus/'");

        $this->press($this->open($url), self::LEAVE, self::FIELDS);

        self::assertResponseRedirects('/konto', Response::HTTP_SEE_OTHER);
        self::assertSame(self::STORED, $this->stored());
        self::assertSame('https://www.instagram.com/seehaus/', $this->connection->fetchOne('SELECT instagram FROM venues'));
        self::assertSame('kontakt', $this->currentScreen());
    }

    public function test_weiter_stores_the_photo_and_the_fields(): void
    {
        $page = $this->press($this->open($this->location($this->logInAsManager())), self::NEXT, self::FIELDS, $this->photoFile());

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER, (string) $page->filter('.field__error')->count());
        self::assertSame(self::STORED, $this->stored());
        self::assertTrue($this->hasPhoto());
        self::assertNotSame('kontakt', $this->currentScreen());
    }

    public function test_an_upload_stays_on_the_screen_and_keeps_the_fields(): void
    {
        $url = $this->location($this->logInAsManager());

        $this->press($this->open($url), self::UPLOAD, self::FIELDS, $this->photoFile());

        self::assertResponseRedirects($url, Response::HTTP_SEE_OTHER);
        $page = $this->client->followRedirect();
        self::assertCount(1, $page->filter('.entry-host .picture__img'));
        self::assertSame('Anna Muster', $page->filter('input[name="entry[contactPerson]"]')->attr('value'));
        self::assertSame(self::STORED, $this->stored());
        self::assertSame('kontakt', $this->currentScreen());
    }

    public function test_the_photo_can_be_removed(): void
    {
        $url = $this->location($this->logInAsManager());
        $page = $this->open($url);
        self::assertCount(0, $page->selectButton('Foto entfernen'));
        $this->press($page, self::UPLOAD, photo: $this->photoFile());

        $this->press($this->client->followRedirect(), 'Foto entfernen', self::FIELDS);

        self::assertResponseRedirects($url, Response::HTTP_SEE_OTHER);
        self::assertFalse($this->hasPhoto());
        self::assertSame(self::STORED, $this->stored());
    }

    public function test_a_refused_photo_is_a_field_error_and_the_screen_stays(): void
    {
        $page = $this->press($this->open($this->location($this->logInAsManager())), self::NEXT, self::FIELDS, $this->photoFile(TestImages::uniformJpeg(100, 201, 10, 20, 30)));

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('Das Foto ist zu hoch', $page->filter('#entry_file_error')->text());
        self::assertSame('Anna Muster', $page->filter('input[name="entry[contactPerson]"]')->attr('value'));
        self::assertFalse($this->hasPhoto());
        self::assertSame('kontakt', $this->currentScreen());
    }

    public function test_the_upload_limiter_refuses(): void
    {
        $manager = $this->logInAsManager();
        $page = $this->open($this->location($manager));
        $limiter = self::getContainer()->get('limiter.portal_upload');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $limiter);
        $limiter->create($manager->id())->consume(60);

        $page = $this->press($page, self::NEXT, self::FIELDS, $this->photoFile());

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        self::assertStringContainsString('sehr viele Fotos hochgeladen', $page->filter('#entry_file_error')->text());
        self::assertFalse($this->hasPhoto());
        self::assertNull($this->stored()['contact_person']);
    }

    public function test_every_field_can_be_left_empty(): void
    {
        $this->press($this->open($this->location($this->logInAsManager())), self::NEXT, array_fill_keys(array_keys(self::FIELDS), ''));

        self::assertResponseStatusCodeSame(Response::HTTP_SEE_OTHER);
        self::assertSame(array_fill_keys(array_keys(self::STORED), null), $this->stored());
    }

    /**
     * @return array<string, string|null>
     */
    private function stored(): array
    {
        /** @var array<string, string|null> $row */
        $row = $this->connection->fetchAssociative('SELECT '.implode(', ', array_keys(self::STORED)).' FROM venues');

        return $row;
    }

    private function hasPhoto(): bool
    {
        return (bool) $this->connection->fetchOne('SELECT hosts_photo IS NOT NULL FROM venues');
    }

    private function currentScreen(): ?string
    {
        $screen = $this->connection->fetchOne('SELECT current_screen FROM portal_submissions');

        return \is_string($screen) ? $screen : null;
    }

    private function auditRows(): int
    {
        return (int) $this->connection->fetchOne('SELECT COUNT(*) FROM admin_audit_log');
    }

    /**
     * What chapter 1 leaves behind.
     *
     * @return string the screen's address
     */
    private function location(PortalUser $manager): string
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);
        $number = $bus->dispatch(new CreateOwnLocation(
            $manager->id(),
            'Seehaus Meilen',
            120,
            '8706 Meilen',
            street: 'Seestrasse 1',
            mainKind: VenueKind::Villa,
            setting: 'lake',
            capacityMin: 20,
            capacityIdealMin: 60,
            capacityIdealMax: 100,
            usage: 'exclusive',
        ))->last(HandledStamp::class)?->getResult();
        self::assertIsInt($number);

        return '/konto/locations/'.$number.'/eintragen/kontakt';
    }

    private function open(string $url): Crawler
    {
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful($url);

        return $page;
    }

    /**
     * Sends the form as the browser does, with the photo when one is chosen.
     *
     * @param array<string, string> $fields
     */
    private function press(Crawler $page, string $button, array $fields = [], ?UploadedFile $photo = null): Crawler
    {
        $form = $page->selectButton($button)->form();
        $values = $form->getPhpValues();
        self::assertIsArray($values['entry']);
        $values['entry'] = $fields + $values['entry'];

        return $this->client->request('POST', $form->getUri(), $values, null === $photo ? [] : ['entry' => ['file' => $photo]]);
    }
}
