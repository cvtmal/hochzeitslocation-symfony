<?php

declare(strict_types=1);

namespace App\Tests\Application\Contributions;

use App\Contributions\Event\InvitationStateChanged;
use App\Contributions\ValueObject\InvitationState;
use App\Contributions\ValueObject\Profession;
use App\Factory\InvitationFactory;
use App\Factory\VenueFactory;
use App\Factory\VenueTranslationFactory;
use App\Tests\Support\Contributions\QuestionnaireFields;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\TestImages;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * The questionnaire behind a personal link (#98, R-91, R-94, R-100, R-101), and the token that must not reach the log.
 */
final class QuestionnaireTest extends WebTestCase
{
    use ClockSensitiveTrait;
    use Factories;

    private KernelBrowser $client;
    private Connection $connection;
    /** @var list<InvitationState> */
    private array $published = [];

    protected function setUp(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $this->client = self::createClient([], ['HTTP_SEC_FETCH_SITE' => 'same-origin']);
        $this->client->disableReboot();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();

        $pool = self::getContainer()->get('cache.contribution_save');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();

        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(InvitationStateChanged::class, function (InvitationStateChanged $event): void {
            $this->published[] = $event->state;
        });
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_the_start_page_leads_to_step_one_with_what_the_invitation_knows(): void
    {
        $venue = VenueFactory::createOne(['name' => 'Einmaliges Haus']);
        VenueTranslationFactory::createOne(['venue' => $venue]);
        $token = InvitationFactory::createOne(['profession' => Profession::Officiant, 'venue' => $venue])->token();

        $this->client->request('GET', '/einladung/'.$token);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Hallo Anna');
        $this->client->clickLink("Los geht's");

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Schritt 1 von 7 · Über dich');
        self::assertInputValueSame('questionnaire[full_name]', 'Anna Muster');
        self::assertSelectorExists('input[name="questionnaire[profession]"][value="officiant"][checked]');
        self::assertSelectorNotExists('[name="questionnaire[back]"]');
        self::assertSelectorExists('main a[href="/datenschutz"]');

        $this->post($token, 1, ['profession' => 'officiant']);
        self::assertResponseRedirects("/einladung/{$token}/schritt/2", 303);
        $this->client->followRedirect();
        self::assertStringStartsWith('Einmaliges Haus', (string) $this->client->getCrawler()->filter('#questionnaire_location')->attr('value'));
        self::assertSelectorExists('#questionnaire_venues option[value^="Einmaliges Haus"]');
        self::assertSame($venue->id(), $this->answers($token)['location']['venue'] ?? null);
    }

    public function test_another_device_goes_on_at_step_five_with_the_questions_of_the_profession(): void
    {
        $token = $this->savedUpTo(4);

        $this->client->getCookieJar()->clear();
        $this->client->request('GET', '/einladung/'.$token);
        self::assertResponseRedirects("/einladung/{$token}/schritt/5", 302);
        $crawler = $this->client->followRedirect();

        self::assertSelectorTextContains('h1', 'DJ und Musik');
        self::assertSame(
            ['questionnaire[dj_acoustics_dancefloor]', 'questionnaire[dj_noise_curfew]', 'questionnaire[dj_power_delivery]', 'questionnaire[dj_sound_system]'],
            $crawler->filter('main textarea')->extract(['name']),
        );
        self::assertSame([InvitationState::Started], $this->published);
    }

    public function test_a_missing_required_field_holds_the_step_and_stores_nothing(): void
    {
        $token = InvitationFactory::createOne()->token();

        $this->post($token, 1, ['email' => '', 'company' => 'Klangwerk']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('[role="alert"]', 'Bitte prüfe die markierten Felder.');
        self::assertSelectorTextSame('#questionnaire_email_error', 'Bitte gib eine gültige E-Mail-Adresse an.');
        self::assertSelectorExists('#questionnaire_email[aria-invalid="true"][aria-describedby="questionnaire_email_error"]');
        self::assertInputValueSame('questionnaire[company]', 'Klangwerk');
        self::assertSame([], $this->answers($token));
        self::assertSame([], $this->published);
    }

    public function test_a_later_step_leads_back_to_the_first_incomplete_one(): void
    {
        $token = InvitationFactory::createOne()->token();

        $this->client->request('GET', "/einladung/{$token}/schritt/4");
        self::assertResponseRedirects("/einladung/{$token}/schritt/1");
        $this->post($token, 7);
        self::assertResponseRedirects("/einladung/{$token}/schritt/1");

        $this->post($token, 1);
        $this->client->request('GET', "/einladung/{$token}/schritt/4");
        self::assertResponseRedirects("/einladung/{$token}/schritt/2");
    }

    public function test_the_way_back_keeps_what_was_typed(): void
    {
        $token = $this->savedUpTo(1);

        $this->post($token, 2, ['location' => '', 'why_special' => 'Die Aus', 'back' => '1']);
        self::assertResponseRedirects("/einladung/{$token}/schritt/1", 303);

        $this->client->request('GET', "/einladung/{$token}/schritt/2");
        self::assertSelectorTextSame('#questionnaire_why_special', 'Die Aus');
        self::assertSelectorExists('button[name="questionnaire[back]"][value="1"]');
    }

    public function test_answers_survive_a_change_of_the_profession(): void
    {
        $token = $this->savedUpTo(5);

        $this->post($token, 1, ['profession' => 'officiant']);
        $this->client->request('GET', "/einladung/{$token}/schritt/5");
        self::assertSelectorNotExists('#questionnaire_dj_noise_curfew');
        self::assertSelectorExists('#questionnaire_ceremony_place');

        $this->post($token, 1);
        $this->client->request('GET', "/einladung/{$token}/schritt/5");
        self::assertSelectorTextSame('#questionnaire_dj_noise_curfew', 'Ab 2 Uhr leise.');
    }

    public function test_a_location_of_the_list_keeps_its_id_and_free_text_has_none(): void
    {
        $venue = VenueFactory::createOne(['name' => 'Einmaliges Haus']);
        VenueTranslationFactory::createOne(['venue' => $venue]);
        $token = $this->savedUpTo(1);

        $this->post($token, 2, ['location' => 'einmaliges haus']);
        self::assertSame(['text' => 'einmaliges haus', 'venue' => $venue->id()], $this->answers($token)['location']);
        $this->post($token, 2);
        self::assertSame(['text' => 'Unser Garten, Stäfa', 'venue' => null], $this->answers($token)['location']);
    }

    public function test_sending_thanks_and_closes_the_questionnaire(): void
    {
        $token = $this->savedUpTo(6);
        $this->client->request('GET', "/einladung/{$token}/danke");
        self::assertResponseRedirects('/einladung/'.$token);

        $this->post($token, 7);
        self::assertResponseRedirects("/einladung/{$token}/danke", 303);
        $recipients = array_map(static fn (mixed $mail): string => $mail instanceof Email ? $mail->getTo()[0]->getAddress() : '', self::getMailerMessages());
        self::assertSame(['anna@example.ch', 'hallo@hochzeitslocation.ch'], $recipients);
        $this->client->followRedirect();
        self::assertSelectorTextSame('h1', 'Danke, Anna, deine Empfehlung ist angekommen');
        self::assertSame('submitted', $this->connection->fetchOne('SELECT state FROM contribution_invitations WHERE token = ?', [$token]));
        self::assertSame([InvitationState::Started, InvitationState::Submitted], $this->published);

        $answers = $this->answers($token);
        self::assertSame(['https://www.youtube.com/watch?v=abc'], $answers['links']);
        foreach (['', '/schritt/1', '/schritt/7'] as $path) {
            $this->client->request('GET', '/einladung/'.$token.$path);
            self::assertResponseRedirects("/einladung/{$token}/danke");
        }
        foreach ([1, 7] as $step) {
            $this->post($token, $step, ['full_name' => 'Jemand']);
            self::assertResponseRedirects("/einladung/{$token}/danke");
            self::assertEmailCount(0);
        }
        self::assertSame($answers, $this->answers($token));
        self::assertCount(2, $this->published);
    }

    public function test_a_failed_mail_does_not_undo_the_sending(): void
    {
        $token = $this->savedUpTo(6);
        $attempts = 0;
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(MessageEvent::class, static function () use (&$attempts): never {
            ++$attempts;
            throw new TransportException('The mail server is down.');
        });

        $this->post($token, 7);

        self::assertResponseRedirects("/einladung/{$token}/danke", 303);
        self::assertSame(2, $attempts);
        self::assertSame('submitted', $this->connection->fetchOne('SELECT state FROM contribution_invitations WHERE token = ?', [$token]));
        self::assertSame([InvitationState::Started, InvitationState::Submitted], $this->published);
    }

    public function test_a_post_from_another_site_is_refused(): void
    {
        $token = InvitationFactory::createOne()->token();

        $this->client->request('POST', "/einladung/{$token}/schritt/1", QuestionnaireFields::step(1), server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->answers($token));
    }

    public function test_the_121st_save_within_an_hour_waits_and_keeps_the_text(): void
    {
        $token = $this->savedUpTo(3);
        for ($save = 4; $save <= 120; ++$save) {
            $this->post($token, 3);
            self::assertResponseStatusCodeSame(303);
        }

        $this->post($token, 3, ['rain_plan' => 'Ins Zelt.']);

        self::assertResponseStatusCodeSame(429);
        self::assertGreaterThan(0, (int) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertSelectorTextContains('[role="alert"]', 'Zu viele Versuche.');
        self::assertSelectorTextSame('#questionnaire_rain_plan', 'Ins Zelt.');
        self::assertSame('In die Scheune.', $this->answers($token)['rain_plan']);
    }

    #[DataProvider('unusable')]
    public function test_an_unusable_link_answers_404_everywhere(string $state): void
    {
        $token = 'locked' === $state ? InvitationFactory::new()->locked()->create()->token() : InvitationFactory::new()->expired()->create()->token();

        foreach (['/schritt/1', '/danke', '/dateien/0197f000-0000-7000-8000-000000000001/original', '/anderes'] as $path) {
            foreach (['GET', 'POST'] as $method) {
                $this->client->request($method, '/einladung/'.$token.$path, 'POST' === $method ? QuestionnaireFields::step(1) : []);
                self::assertResponseStatusCodeSame(404, $method.' '.$path);
                self::assertSelectorTextContains('h1', 'nicht mehr gültig');
                self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusable(): iterable
    {
        yield 'locked' => ['locked'];
        yield 'expired' => ['expired'];
    }

    public function test_no_address_below_a_link_puts_the_token_into_the_log(): void
    {
        $invitation = InvitationFactory::createOne();
        $token = $invitation->token();
        $file = QuestionnaireFiles::store(self::getContainer(), $invitation->id(), 'Foto.jpg', TestImages::jpeg());
        $log = tempnam(sys_get_temp_dir(), 'questionnaire-log-');
        self::assertIsString($log);
        $before = ini_set('error_log', $log);
        self::assertIsString($before);

        try {
            foreach ([
                ['POST', '', 303], ['GET', '/', 301], ['PUT', '/schritt/1', 303], ['GET', '/schritt/99', 302], ['GET', '/schritt/x', 303],
                ['GET', '/dateien/'.$file.'/original', 200], ['GET', '/dateien/x/original', 404], ['GET', '/dateien/'.$file.'/anderes', 303],
                ['POST', '/danke', 303], ['GET', '/a/b/c', 303], ['GET', '/a%0Ab', 303],
                // Not UTF-8: a route with the option utf8 never matches these.
                ['GET', '/%FF', 303], ['GET', '/schritt/%FF', 303], ['GET', '%FF', 404],
            ] as [$method, $path, $status]) {
                $this->client->request($method, '/einladung/'.$token.$path);
                self::assertResponseStatusCodeSame($status, $method.' '.$path);
                self::assertResponseHeaderSame('Referrer-Policy', 'strict-origin');
                $this->client->request($method, '/einladung/unbekannter-link'.$path);
                // The router itself takes a trailing slash away, before it looks at the token.
                self::assertResponseStatusCodeSame('/' === $path ? 301 : 404, $method.' '.$path);
            }

            // Proves that this file is where the log goes. The test client ignores the policy and would send the referer.
            $this->client->getHistory()->clear();
            $this->client->request('GET', '/gibt/es/nicht');
            self::assertResponseStatusCodeSame(404);
        } finally {
            ini_set('error_log', $before);
            $written = (string) file_get_contents($log);
            unlink($log);
        }

        self::assertStringContainsString('/gibt/es/nicht', $written);
        self::assertStringNotContainsString($token, $written);
        self::assertStringNotContainsString('unbekannter-link', $written);
    }

    /**
     * @param array<string, mixed> $changes
     */
    private function post(string $token, int $step, array $changes = []): void
    {
        $this->client->request('POST', "/einladung/{$token}/schritt/{$step}", QuestionnaireFields::step($step, $changes));
    }

    private function savedUpTo(int $step): string
    {
        $token = InvitationFactory::createOne()->token();
        for ($number = 1; $number <= $step; ++$number) {
            $this->post($token, $number);
            self::assertResponseRedirects("/einladung/{$token}/schritt/".($number + 1), 303);
        }

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function answers(string $token): array
    {
        $answers = $this->connection->fetchOne('SELECT s.answers FROM contribution_submissions s JOIN contribution_invitations i ON i.id = s.invitation_id WHERE i.token = ?', [$token]);

        return \is_string($answers) ? json_decode($answers, true, flags: \JSON_THROW_ON_ERROR) : [];
    }
}
