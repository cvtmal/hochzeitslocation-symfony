<?php

declare(strict_types=1);

namespace App\Tests\Application\Portal;

use App\Admin\ValueObject\AdminRole;
use App\Factory\AdminUserFactory;
use App\Portal\Event\PackageRequested;
use App\Tests\Support\Portal\PackageRequestFields;
use App\Venues\ValueObject\Package;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Test\Factories;

/**
 * #67: `POST /fuer-locations/anfrage`. The client shares the test's connection (no reboot), so what the CRM
 * writes is visible here and rolled back afterwards. The limiter's pool is cleared per test, and a browser's
 * `Sec-Fetch-Site` header is sent unless a test replaces it. One staff member is active, because with nobody
 * to take the task the CRM writes nothing.
 */
final class OfferRequestTest extends WebTestCase
{
    use Factories;

    private const string PAGE = '/fuer-locations';
    private const string PATH = '/fuer-locations/anfrage';

    private KernelBrowser $client;
    private Connection $connection;
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        $this->em = $em;
        $this->connection = $em->getConnection();
        $this->connection->beginTransaction();
        $pool = self::getContainer()->get('cache.portal_package_request');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
    }

    protected function tearDown(): void
    {
        $this->em->clear();
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_success_mails_staff_publishes_and_redirects_to_the_confirmation(): void
    {
        $received = $this->listen();

        $this->post(PackageRequestFields::valid(['package' => 'premium']));

        self::assertResponseStatusCodeSame(303);
        $this->assertPrivate();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringStartsWith('http://localhost'.self::PAGE.'?', $location);
        self::assertStringContainsString('anfrage=gesendet', $location);
        self::assertStringContainsString('_hash=', $location);
        self::assertStringEndsWith('#anfrage', $location);

        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame([self::getContainer()->getParameter('site.contact_email')], self::addresses($mail->getTo()));
        self::assertSame(['laura@seeblick.example.ch'], self::addresses($mail->getReplyTo()));
        self::assertSame('Neue Paketanfrage: Schloss Seeblick', $mail->getSubject());
        $html = (string) $mail->getHtmlBody();
        foreach (['Premium', 'Laura Keller', 'Schloss Seeblick', 'laura@seeblick.example.ch', '044 123 45 67', 'Was ist im Paket alles dabei?'] as $fact) {
            self::assertStringContainsString($fact, $html);
        }

        self::assertCount(1, $received->events);
        $event = $received->events[0];
        self::assertTrue(Uuid::isValid($event->requestId));
        self::assertSame(
            ['Laura Keller', 'Schloss Seeblick', 'laura@seeblick.example.ch', '044 123 45 67', Package::Premium, "Guten Tag\n\nWas ist im Paket alles dabei?"],
            [$event->name, $event->location, $event->email, $event->phone, $event->package, $event->message],
        );

        $crawler = $this->client->followRedirect();

        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('#anfrage form');
        self::assertSelectorExists('#anfrage .inquiry-form--sent .inquiry-form__sent-icon');
        self::assertSelectorTextContains('#anfrage h3', 'Danke');
        self::assertSame(self::PAGE.'#anfrage', $crawler->filter('#anfrage .inquiry-form--sent a')->attr('href'));
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));
    }

    public function test_the_page_shows_the_form_with_every_field(): void
    {
        $crawler = $this->client->request('GET', self::PAGE);

        self::assertResponseIsSuccessful();
        $form = $crawler->filter('#anfrage form');
        self::assertSame(self::PATH.'#anfrage', $form->attr('action'));
        self::assertSame('post', $form->attr('method'));
        self::assertSame(
            ['package_request[package]', 'package_request[package]', 'package_request[name]', 'package_request[location]', 'package_request[email]', 'package_request[phone]', 'package_request[message]', 'package_request[website]', 'package_request[_token]'],
            $form->filter('input, textarea')->each(static fn (Crawler $field): ?string => $field->attr('name')),
        );
        self::assertSame(['Standard', 'Premium'], $form->filter('fieldset label')->each(static fn (Crawler $label): string => $label->text()));
        self::assertSame(['standard'], $form->filter('input[type="radio"][checked]')->each(static fn (Crawler $radio): ?string => $radio->attr('value')));
        self::assertSame('csrf-token', $form->filter('input[name="package_request[_token]"]')->attr('value'));
        self::assertSame('/datenschutz', $form->filter('.inquiry-form__privacy a')->attr('href'));
        self::assertSelectorNotExists('#anfrage [role="alert"]');
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('public'));
        self::assertFalse($this->client->getResponse()->headers->has('Set-Cookie'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function flagsThatAreNotOurs(): iterable
    {
        yield 'unsigned' => ['unsigned'];
        yield 'tampered' => ['tampered'];
        yield 'an array' => ['array'];
    }

    #[DataProvider('flagsThatAreNotOurs')]
    public function test_a_flag_we_did_not_sign_shows_the_form(string $case): void
    {
        $url = match ($case) {
            'unsigned' => self::PAGE.'?anfrage=gesendet',
            'tampered' => $this->signed(self::PAGE.'?anfrage=gesendet').'x',
            default => $this->signed(self::PAGE.'?anfrage%5B%5D=gesendet'),
        };

        $this->client->request('GET', $url);

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('#anfrage form');
        self::assertSelectorNotExists('.inquiry-form--sent');
    }

    public function test_a_request_reaches_the_crm_as_one_entry_and_one_open_task_on_a_location(): void
    {
        $this->post(PackageRequestFields::valid());

        self::assertResponseStatusCodeSame(303);
        $companies = $this->connection->fetchAllAssociative('SELECT id, name, email, phone FROM crm_companies');
        self::assertCount(1, $companies);
        self::assertSame(['Schloss Seeblick', 'laura@seeblick.example.ch', '044 123 45 67'], [$companies[0]['name'], $companies[0]['email'], $companies[0]['phone']]);
        self::assertSame(['package_request'], $this->connection->fetchFirstColumn('SELECT type_code FROM crm_activities'));
        self::assertSame([$companies[0]['id']], $this->connection->fetchFirstColumn('SELECT company_id FROM crm_activity_companies'));
        self::assertSame(
            [['company_id' => $companies[0]['id'], 'done_at' => null]],
            $this->connection->fetchAllAssociative('SELECT company_id, done_at FROM crm_tasks'),
        );
    }

    public function test_the_longest_location_and_phone_the_form_takes_fit_the_crm(): void
    {
        $location = str_repeat('ä', 150);
        $phone = str_repeat('0', 40);

        $this->post(PackageRequestFields::valid(['location' => $location, 'phone' => $phone]));

        self::assertResponseStatusCodeSame(303);
        self::assertSame([['name' => $location, 'phone' => $phone]], $this->connection->fetchAllAssociative('SELECT name, phone FROM crm_companies'));
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_tasks'));
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string, string}> overrides, the field's id, its message
     */
    public static function refusedValues(): iterable
    {
        yield 'no name' => [['name' => ''], 'package_request_name', 'Bitte gib deinen Namen an.'];
        yield 'a location of 151 characters' => [['location' => str_repeat('ä', 151)], 'package_request_location', 'Der Name der Location darf höchstens 150 Zeichen lang sein.'];
        yield 'a phone number of 41 characters' => [['phone' => str_repeat('0', 41)], 'package_request_phone', 'Die Telefonnummer darf höchstens 40 Zeichen lang sein.'];
        yield 'a line break in the name' => [['name' => "Laura\nKeller"], 'package_request_name', 'Der Name enthält ungültige Zeichen.'];
        yield 'a line break in the location' => [['location' => "Schloss\r\nBcc: x@example.ch"], 'package_request_location', 'Der Name der Location enthält ungültige Zeichen.'];
        yield 'invalid UTF-8 in the name' => [['name' => "Laura \xC3\x28"], 'package_request_name', 'Der Text enthält ungültige Zeichen.'];
        yield 'invalid UTF-8 and a line break in the location' => [['location' => "Schloss\n\xC3\x28"], 'package_request_location', 'Der Text enthält ungültige Zeichen.'];
        yield 'invalid UTF-8 in the message' => [['message' => "Hallo \xFF"], 'package_request_message', 'Der Text enthält ungültige Zeichen.'];
        yield 'an address with two dots' => [['email' => 'a..b@example.ch'], 'package_request_email', 'Bitte gib eine gültige E-Mail-Adresse an.'];
        yield 'an unknown package' => [['package' => 'gold'], 'package_request_package', 'Bitte wähle ein Paket.'];
        yield 'the free package' => [['package' => 'free'], 'package_request_package', 'Bitte wähle ein Paket.'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('refusedValues')]
    public function test_a_refused_value_is_an_error_on_its_field(array $overrides, string $id, string $message): void
    {
        $received = $this->listen();

        $crawler = $this->post(PackageRequestFields::valid($overrides));

        self::assertResponseStatusCodeSame(422);
        $this->assertPrivate();
        // Invalid UTF-8 also gets Symfony's own charset sentence from `Length`, so the field's text holds ours, not only ours.
        self::assertStringContainsString($message, $crawler->filter('#'.$id.'_error')->text());
        self::assertSelectorTextContains('#anfrage [role="alert"]', 'Bitte prüfe deine Angaben.');
        self::assertEmailCount(0);
        self::assertSame([], $received->events);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_activities'));
    }

    public function test_an_invalid_request_keeps_the_values_and_links_the_error_to_its_field(): void
    {
        $crawler = $this->post(PackageRequestFields::valid(['name' => '', 'package' => 'premium']));

        self::assertResponseStatusCodeSame(422);
        $name = $crawler->filter('#package_request_name');
        self::assertSame('true', $name->attr('aria-invalid'));
        self::assertSame('package_request_name_error', $name->attr('aria-describedby'));
        self::assertSame('Schloss Seeblick', $crawler->filter('#package_request_location')->attr('value'));
        self::assertSame('laura@seeblick.example.ch', $crawler->filter('#package_request_email')->attr('value'));
        self::assertSame('044 123 45 67', $crawler->filter('#package_request_phone')->attr('value'));
        self::assertStringContainsString('Was ist im Paket alles dabei?', $crawler->filter('#package_request_message')->text());
        self::assertSame('premium', $crawler->filter('#anfrage input[type="radio"][checked]')->attr('value'));
        self::assertSame('Paket anfragen', $crawler->filter('main section#anfrage h2')->text());
        self::assertCount(1, $crawler->filter('main h1'));
    }

    public function test_a_request_without_a_package_names_the_group(): void
    {
        $fields = PackageRequestFields::valid();
        unset($fields['package_request']['package']);

        $crawler = $this->post($fields);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('package_request_package_error', $crawler->filter('#anfrage fieldset')->attr('aria-describedby'));
        self::assertSame('Bitte wähle ein Paket.', $crawler->filter('#package_request_package_error')->text());
    }

    public function test_a_post_without_the_form_is_refused(): void
    {
        $this->client->request('POST', self::PATH, [], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(422);
        $this->assertPrivate();
        self::assertEmailCount(0);
    }

    public function test_the_honeypot_gets_the_confirmation_and_nothing_happens(): void
    {
        $received = $this->listen();

        $this->post(PackageRequestFields::valid(['website' => 'https://spam.example']));

        self::assertResponseStatusCodeSame(303);
        $this->assertPrivate();
        self::assertStringContainsString('anfrage=gesendet', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertEmailCount(0);
        self::assertSame([], $received->events);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_activities'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_tasks'));
    }

    public function test_the_sixth_valid_request_within_an_hour_is_rate_limited(): void
    {
        for ($i = 1; $i <= 5; ++$i) {
            $this->post(PackageRequestFields::valid(['message' => 'Anfrage '.$i]));
            self::assertResponseStatusCodeSame(303);
        }

        $crawler = $this->post(PackageRequestFields::valid(['name' => 'Sechste']));

        self::assertResponseStatusCodeSame(429);
        $this->assertPrivate();
        self::assertMatchesRegularExpression('/^\d+$/', (string) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertSelectorTextContains('#anfrage [role="alert"]', 'mehrere Anfragen');
        self::assertSame('Sechste', $crawler->filter('#package_request_name')->attr('value'));
        self::assertEmailCount(0);
        self::assertSame(5, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_activities'));
    }

    public function test_invalid_requests_do_not_count_against_the_limit(): void
    {
        for ($i = 1; $i <= 6; ++$i) {
            $this->post(PackageRequestFields::valid(['name' => '']));
            self::assertResponseStatusCodeSame(422);
        }

        $this->post(PackageRequestFields::valid());

        self::assertResponseStatusCodeSame(303);
    }

    public function test_a_cross_site_post_is_refused(): void
    {
        $this->post(PackageRequestFields::valid(), ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertEmailCount(0);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_activities'));
    }

    public function test_a_failing_staff_mail_answers_503_and_tells_the_crm_nothing(): void
    {
        $received = $this->listen();
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $failed = false;
        $dispatcher->addListener(MessageEvent::class, static function (MessageEvent $event) use (&$failed): void {
            if ($event->isQueued()) {
                $failed = true;
                throw new TransportException('The mail server is gone.');
            }
        }, 50);

        $crawler = $this->post(PackageRequestFields::valid());

        self::assertTrue($failed, 'The staff mail was never attempted.');
        self::assertResponseStatusCodeSame(503);
        $this->assertPrivate();
        self::assertEmailCount(0);
        self::assertSelectorTextContains('#anfrage [role="alert"]', 'konnte nicht gesendet werden');
        self::assertSame('Laura Keller', $crawler->filter('#package_request_name')->attr('value'));
        self::assertSame([], $received->events);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_activities'));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_tasks'));
    }

    public function test_get_is_not_allowed(): void
    {
        $this->client->request('GET', self::PATH);

        self::assertResponseStatusCodeSame(405);
    }

    /**
     * @param array<string, mixed>  $fields
     * @param array<string, string> $server
     */
    private function post(array $fields, array $server = []): Crawler
    {
        return $this->client->request('POST', self::PATH, $fields, [], $server + ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    /**
     * @return object{events: list<PackageRequested>}
     */
    private function listen(): object
    {
        $received = new class {
            /** @var list<PackageRequested> */
            public array $events = [];
        };
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(PackageRequested::class, static function (PackageRequested $event) use ($received): void {
            $received->events[] = $event;
        });

        return $received;
    }

    private function signed(string $path): string
    {
        $signer = self::getContainer()->get('uri_signer');
        self::assertInstanceOf(UriSigner::class, $signer);

        return $signer->sign('http://localhost'.$path);
    }

    /**
     * @param array<Address> $addresses
     *
     * @return list<string>
     */
    private static function addresses(array $addresses): array
    {
        return array_values(array_map(static fn (Address $address): string => $address->getAddress(), $addresses));
    }

    private function assertPrivate(): void
    {
        $response = $this->client->getResponse();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('private', $cacheControl);
        self::assertStringContainsString('no-store', $cacheControl);
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        self::assertFalse($response->headers->has('Set-Cookie'));
        self::assertSame([], $response->headers->getCookies());
    }
}
