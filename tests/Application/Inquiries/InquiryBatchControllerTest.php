<?php

declare(strict_types=1);

namespace App\Tests\Application\Inquiries;

use App\Inquiries\Mailer\InquiryMailer;
use App\Shared\Security\ClientIpKey;
use App\Tests\Integration\Geo\ImportsTownDataset;
use App\Tests\Support\Inquiries\InquiryFormFields;
use App\Tests\Support\Inquiries\SubmitsInquiries;
use App\Tests\Support\Venues\DetailVenues;
use App\Venues\Entity\Venue;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Zenstruck\Foundry\Test\Factories;

/**
 * `/anfrage` (#74): one inquiry to up to ten venues. GET shows the chosen venues, POST stores one
 * row per venue with a shared batch id, mails each venue and sends the couple one confirmation,
 * and the signed `/anfrage/gesendet` confirms it.
 */
final class InquiryBatchControllerTest extends WebTestCase
{
    use Factories;
    use ImportsTownDataset;
    use SubmitsInquiries;

    private const OVERRIDE = 'override@hochzeitslocation.test';
    private const GUEST = 'anna@example.ch';

    protected function setUp(): void
    {
        $this->start();
    }

    protected function tearDown(): void
    {
        $this->finish();
        parent::tearDown();
    }

    public function test_three_venues_make_three_venue_mails_one_couple_mail_and_three_crm_inquiries(): void
    {
        $numbers = $this->venues(3);
        $received = $this->listen();

        $this->postBatch($numbers, InquiryFormFields::valid());

        self::assertResponseStatusCodeSame(303);
        $this->assertPrivate();
        $location = (string) $this->client->getResponse()->headers->get('Location');
        self::assertStringContainsString('/anfrage/gesendet?', $location);
        self::assertStringContainsString('_hash=', $location);

        $rows = $this->rows();
        self::assertCount(3, $rows);
        $batchIds = array_unique(array_column($rows, 'batch_id'));
        self::assertCount(1, $batchIds);
        self::assertNotNull($batchIds[0]);
        self::assertEqualsCanonicalizing($numbers, array_column($rows, 'venue_number'));
        self::assertSame(['sent', 'sent', 'sent'], array_column($rows, 'venue_mail_status'));
        self::assertSame(['sent', 'sent', 'sent'], array_column($rows, 'guest_mail_status'));

        $sent = $this->sentMails();
        self::assertSame([self::OVERRIDE => 3, self::GUEST => 1], array_count_values(array_map(static fn (Email $mail): string => $mail->getTo()[0]->getAddress(), $sent)));
        $originals = [];
        foreach ($sent as $mail) {
            $header = $mail->getHeaders()->get(InquiryMailer::ORIGINAL_RECIPIENT_HEADER);
            if (null !== $header) {
                $originals[] = $header->getBodyAsString();
            }
        }
        self::assertEqualsCanonicalizing(array_map(static fn (int $number): string => 'info@venue-'.$number.'.example', $numbers), $originals);

        $ids = array_column($rows, 'id');
        self::assertEqualsCanonicalizing($ids, $received->ids);
        self::assertEqualsCanonicalizing($ids, $this->connection->fetchFirstColumn('SELECT inquiry_id FROM crm_inquiry_links'));

        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Danke');
        self::assertCount(3, $crawler->filter('.batch-inquiry__sent-list li'));
    }

    public function test_an_eleventh_venue_is_refused(): void
    {
        $numbers = $this->venues(11);

        $this->postBatch($numbers, InquiryFormFields::valid());

        self::assertResponseStatusCodeSame(422);
        $this->assertPrivate();
        self::assertSelectorTextContains('.inquiry-form__summary', 'höchstens 10 Locations');
        self::assertSame([], $this->rows());
        self::assertEmailCount(0);

        $crawler = $this->get($numbers);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.batch-inquiry__notices', 'Die ersten 10 sind ausgewählt.');
        self::assertCount(11, $crawler->filter('input[name="nr[]"]'));
        self::assertCount(10, $crawler->filter('input[name="nr[]"][checked]'));
        self::assertSame((string) $numbers[10], $crawler->filter('input[name="nr[]"]:not([checked])')->attr('value'));
    }

    public function test_an_unpublished_or_unknown_venue_is_refused_with_a_message(): void
    {
        [$open] = $this->venues(1);
        [$gone] = $this->venues(1, 'venue-offline');
        $offline = $this->venueByNumber($gone);
        $offline->unpublish();
        $this->em->flush();
        $refusing = DetailVenues::minimal()->number();
        $chosen = [$open, $gone, $refusing, 2147480000];

        $crawler = $this->get($chosen);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.batch-inquiry__notices', 'Einige gewählte Locations gibt es nicht mehr.');
        self::assertSelectorTextContains('.batch-inquiry__notices', 'Gartenhaus Minimal nimmt gerade keine Anfragen entgegen.');
        self::assertSame([(string) $open], $crawler->filter('input[name="nr[]"]')->each(static fn (Crawler $box): string => (string) $box->attr('value')));

        $crawler = $this->postBatch($chosen, InquiryFormFields::valid());

        self::assertResponseStatusCodeSame(422);
        $this->assertPrivate();
        $summary = $crawler->filter('.inquiry-form__summary')->text();
        self::assertStringContainsString('Einige gewählte Locations gibt es nicht mehr.', $summary);
        self::assertStringContainsString('Gartenhaus Minimal nimmt gerade keine Anfragen entgegen.', $summary);
        self::assertSame([(string) $open], $crawler->filter('input[name="nr[]"]')->each(static fn (Crawler $box): string => (string) $box->attr('value')));
        self::assertSame([], $this->rows());
        self::assertEmailCount(0);
    }

    public function test_a_batch_consumes_one_limiter_token(): void
    {
        $numbers = $this->venues(3);

        $this->postBatch($numbers, InquiryFormFields::valid());

        self::assertResponseStatusCodeSame(303);
        $factory = self::getContainer()->get('limiter.inquiry_submit');
        self::assertInstanceOf(RateLimiterFactoryInterface::class, $factory);
        $keys = self::getContainer()->get(ClientIpKey::class);
        self::assertInstanceOf(ClientIpKey::class, $keys);
        $key = $keys->of(Request::create('/', server: ['REMOTE_ADDR' => '127.0.0.1']));
        self::assertSame(4, $factory->create($key)->consume(0)->getRemainingTokens());
    }

    public function test_honeypot_stores_nothing(): void
    {
        $numbers = $this->venues(2);
        $received = $this->listen();

        $this->postBatch($numbers, InquiryFormFields::valid(['website' => 'https://spam.example']));

        self::assertResponseStatusCodeSame(303);
        $this->assertPrivate();
        self::assertStringContainsString('/anfrage/gesendet?', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame([], $this->rows());
        self::assertEmailCount(0);
        self::assertSame([], $received->ids);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_inquiry_links'));

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Danke');
    }

    public function test_too_fast_is_refused(): void
    {
        $numbers = $this->venues(2);

        $crawler = $this->postBatch($numbers, InquiryFormFields::valid(['started' => InquiryFormFields::tokenFrom('now')]));

        self::assertResponseStatusCodeSame(422);
        $this->assertPrivate();
        self::assertSelectorTextContains('.inquiry-form__summary', 'Das ging sehr schnell.');
        self::assertSame(self::GUEST, $crawler->filter('#inquiry_email')->attr('value'));
        self::assertSame([], $this->rows());
        self::assertEmailCount(0);
    }

    public function test_get_is_publicly_cacheable_and_noindex(): void
    {
        $numbers = $this->venues(2);

        $crawler = $this->get($numbers);

        self::assertResponseIsSuccessful();
        $response = $this->client->getResponse();
        $cacheControl = (string) $response->headers->get('Cache-Control');
        self::assertStringContainsString('public', $cacheControl);
        self::assertStringContainsString('s-maxage=86400', $cacheControl);
        self::assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        self::assertSame([], $response->headers->getCookies());
        self::assertSame('noindex, nofollow', $crawler->filter('meta[name="robots"]')->attr('content'));
        self::assertSame('Frag bis zu 10 Hochzeitslocations mit einem Formular an.', $crawler->filter('meta[name="description"]')->attr('content'));
        self::assertCount(2, $crawler->filter('input[name="nr[]"][checked]'));
    }

    public function test_post_is_no_store(): void
    {
        $numbers = $this->venues(1);

        $this->postBatch($numbers, InquiryFormFields::valid(['firstName' => '']));
        self::assertResponseStatusCodeSame(422);
        $this->assertPrivate();

        $this->postBatch($numbers, InquiryFormFields::valid());
        self::assertResponseStatusCodeSame(303);
        $this->assertPrivate();
    }

    public function test_confirmation_needs_a_valid_signature(): void
    {
        $numbers = $this->venues(2);
        $this->postBatch($numbers, InquiryFormFields::valid(['website' => 'https://spam.example']));
        $signed = (string) $this->client->getResponse()->headers->get('Location');

        $this->client->request('GET', $signed);
        self::assertResponseIsSuccessful();
        self::assertSame('noindex, nofollow', $this->client->getResponse()->headers->get('X-Robots-Tag'));

        $this->client->request('GET', str_replace('nr%5B0%5D='.$numbers[0], 'nr%5B0%5D='.$numbers[1], $signed));
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/anfrage/gesendet?nr[]='.$numbers[0]);
        self::assertResponseStatusCodeSame(404);
        self::assertSame('noindex, nofollow', $this->client->getResponse()->headers->get('X-Robots-Tag'));
    }

    /**
     * The first venue mail fails, as `SubmitInquiryMailErrorTest` fails one: in the mailer's bus,
     * once. The resubmit finds the three rows as repeats, mails only the venue that missed it, and
     * sends the couple's one confirmation.
     */
    public function test_a_failed_venue_mail_answers_503_and_a_resubmit_sends_one_couple_mail(): void
    {
        $numbers = $this->venues(3);
        $received = $this->listen();
        $this->failFirstMailTo(self::OVERRIDE);

        $crawler = $this->postBatch($numbers, InquiryFormFields::valid(['lastName' => 'Behalten']));

        self::assertResponseStatusCodeSame(503);
        $this->assertPrivate();
        self::assertSelectorTextContains('.inquiry-form__summary', 'nicht an alle Locations zugestellt');
        self::assertSame('Behalten', $crawler->filter('#inquiry_lastName')->attr('value'));
        self::assertCount(3, $crawler->filter('input[name="nr[]"][checked]'));
        $rows = $this->rows();
        self::assertCount(3, $rows);
        self::assertSame(['failed', 'sent', 'sent'], array_column($rows, 'venue_mail_status'));
        self::assertSame(['skipped', 'pending', 'pending'], array_column($rows, 'guest_mail_status'));
        self::assertSame([self::OVERRIDE, self::OVERRIDE], $this->recipients());

        $this->postBatch($numbers, InquiryFormFields::valid(['lastName' => 'Behalten']));

        self::assertResponseStatusCodeSame(303);
        self::assertEqualsCanonicalizing([self::OVERRIDE, self::GUEST], $this->recipients());
        $after = $this->rows();
        self::assertSame(array_column($rows, 'id'), array_column($after, 'id'));
        self::assertSame(['sent', 'sent', 'sent'], array_column($after, 'venue_mail_status'));
        self::assertSame(['sent', 'sent', 'sent'], array_column($after, 'guest_mail_status'));
        self::assertEqualsCanonicalizing(array_column($rows, 'id'), $received->ids);
    }

    public function test_the_single_venue_form_stores_no_batch_and_sends_its_guest_copy(): void
    {
        DetailVenues::full($this->em);

        $this->post(DetailVenues::FULL_SLUG, InquiryFormFields::valid());

        self::assertResponseStatusCodeSame(303);
        $rows = $this->rows();
        self::assertCount(1, $rows);
        self::assertNull($rows[0]['batch_id']);
        self::assertSame('sent', $rows[0]['guest_mail_status']);
        self::assertEqualsCanonicalizing([self::OVERRIDE, self::GUEST], $this->recipients());
    }

    /**
     * Published venues that take inquiries, each with its own address.
     *
     * @return list<int>
     */
    private function venues(int $count, string $prefix = 'venue'): array
    {
        $numbers = [];
        for ($i = 1; $i <= $count; ++$i) {
            $venue = DetailVenues::minimal($prefix.'-'.$i, ucfirst($prefix).' '.$i);
            $venue->changeContact(null, 'info@venue-'.$venue->number().'.example', null, null);
            $numbers[] = $venue->number();
        }
        $this->em->flush();

        return $numbers;
    }

    private function venueByNumber(int $number): Venue
    {
        $venue = $this->em->getRepository(Venue::class)->findOneBy(['number' => $number]);
        self::assertNotNull($venue);

        return $venue;
    }

    /**
     * @param list<int> $numbers
     */
    private function get(array $numbers): Crawler
    {
        return $this->client->request('GET', '/anfrage?'.http_build_query(['nr' => $numbers]));
    }

    /**
     * @param list<int>            $numbers
     * @param array<string, mixed> $fields
     */
    private function postBatch(array $numbers, array $fields): Crawler
    {
        return $this->client->request('POST', '/anfrage', $fields + ['nr' => array_map('strval', $numbers)], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
    }

    /**
     * The mails the last request sent (each mail logs a queued and a sent event).
     *
     * @return list<Email>
     */
    private function sentMails(): array
    {
        $mails = [];
        foreach (self::getMailerEvents() as $event) {
            $message = $event->getMessage();
            if (!$event->isQueued() && $message instanceof Email) {
                $mails[] = $message;
            }
        }

        return $mails;
    }

    /**
     * @return list<string>
     */
    private function recipients(): array
    {
        return array_map(static fn (Email $mail): string => $mail->getTo()[0]->getAddress(), $this->sentMails());
    }

    private function failFirstMailTo(string $recipient): void
    {
        $failed = false;
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(MessageEvent::class, static function (MessageEvent $event) use ($recipient, &$failed): void {
            $message = $event->getMessage();
            if ($event->isQueued() || $failed || !$message instanceof Email) {
                return;
            }
            foreach ($message->getTo() as $to) {
                if ($to->getAddress() === $recipient) {
                    $failed = true;

                    throw new \RuntimeException('A mail error.');
                }
            }
        });
    }
}
