<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\ActivityType;
use App\Crm\Entity\DealOffer;
use App\Crm\Mailer\CrmMailer;
use App\Crm\OfferConfirmationFields;
use App\Crm\ValueObject\ConfirmationField;
use App\Crm\ValueObject\OfferConfirmationField;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\DealOfferFactory;
use App\Tests\Support\Admin\AdminSession;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Mailer\Event\MessageEvent;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;
use Zenstruck\Foundry\Test\Factories;

/**
 * A venue confirms its offer on /angebot/{token} (#124, R-120, R-121). What the command writes is in
 * `ConfirmDealOfferTest`; the page's other cases are in `OfferPageTest`.
 */
final class OfferConfirmationTest extends WebTestCase
{
    use AdminSession {
        setUp as private startClient;
    }
    use ClockSensitiveTrait;
    use Factories;

    private const string NOW = '2027-01-01 10:00:00 UTC';

    private AdminUser $sales;

    protected function setUp(): void
    {
        self::mockTime(self::NOW);
        $this->startClient();
        foreach (['cache.offer_view', 'cache.offer_confirm'] as $name) {
            $pool = self::getContainer()->get($name);
            self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
            $pool->clear();
        }
        // The task «Rechnung stellen» needs an administrator.
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $this->sales = AdminUserFactory::createOne(['email' => 'verkauf@example.test']);
    }

    public function test_the_venue_confirms_and_the_page_says_thank_you(): void
    {
        $offer = $this->offer();

        $this->client->submit($this->form($offer, ['invoice_company' => '  Seeblick AG ', 'invoice_town' => 'Thun', 'remark' => 'Bitte per Post.']));

        self::assertResponseRedirects('/angebot/'.$offer->token(), 303);
        $this->assertPersonal();
        self::assertEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertSame('Schloss Seeblick hat das Angebot bestätigt', $mail->getSubject());
        self::assertSame('verkauf@example.test', $mail->getHeaders()->get(CrmMailer::ORIGINAL_RECIPIENT_HEADER)?->getBodyAsString());
        self::assertStringContainsString('"http://localhost/admin/crm/deals/'.$offer->deal()->id().'"', (string) $mail->getHtmlBody());
        self::assertSame('won', $this->stage($offer));
        self::assertEquals(['invoice_company' => 'Seeblick AG', 'invoice_town' => 'Thun', 'remark' => 'Bitte per Post.'], $this->answers($offer));

        $this->client->followRedirect();
        $this->assertThanks();

        self::mockTime(new \DateTimeImmutable(self::NOW)->modify(\sprintf('+%d days', DealOffer::VALID_DAYS + 1)));
        $this->client->request('GET', '/angebot/'.$offer->token());
        $this->assertThanks();
    }

    public function test_without_a_sales_person_everybody_gets_the_mail(): void
    {
        $offer = DealOfferFactory::createOne(['deal' => DealFactory::new()->inStage('offer')]);

        $this->client->submit($this->form($offer));

        self::assertResponseRedirects('/angebot/'.$offer->token(), 303);
        $recipients = array_map(static fn (RawMessage $mail): ?string => $mail instanceof Email ? $mail->getHeaders()->get(CrmMailer::ORIGINAL_RECIPIENT_HEADER)?->getBodyAsString() : null, self::getMailerMessages());
        self::assertEqualsCanonicalizing($this->connection->fetchFirstColumn('SELECT email FROM admin_users WHERE is_active'), $recipients);
        self::assertGreaterThan(1, \count($recipients));
    }

    public function test_an_empty_form_confirms_too(): void
    {
        $offer = $this->offer();

        $this->client->submit($this->form($offer));

        self::assertResponseRedirects('/angebot/'.$offer->token(), 303);
        self::assertSame([], $this->answers($offer));
        self::assertSame('won', $this->stage($offer));
    }

    public function test_a_wrong_answer_is_named_at_its_field_and_the_others_stay(): void
    {
        $offer = $this->offer();

        $page = $this->client->submit($this->form($offer, ['invoice_company' => 'Seeblick AG', 'invoice_postcode' => '12345678901', 'invoice_email' => 'keine-adresse']));

        self::assertResponseStatusCodeSame(422);
        $this->assertPersonal();
        self::assertSame('Bitte prüfe deine Angaben.', $page->filter('.inquiry-form__summary[role="alert"]')->text());
        foreach (['invoice_postcode' => 'Bitte höchstens 10 Zeichen eingeben.', 'invoice_email' => 'Bitte eine gültige E-Mail-Adresse eingeben.'] as $field => $message) {
            $input = $page->filter('#offer_confirmation_'.$field);
            self::assertSame('true', $input->attr('aria-invalid'));
            self::assertSame($message, $page->filter('#'.$input->attr('aria-describedby'))->text());
        }
        self::assertSame('Seeblick AG', $page->filter('#offer_confirmation_invoice_company')->attr('value'));
        self::assertSame('keine-adresse', $page->filter('#offer_confirmation_invoice_email')->attr('value'));
        $this->assertNotConfirmed($offer);
    }

    #[DataProvider('dirtyTexts')]
    public function test_a_text_the_database_cannot_hold_is_refused(string $text): void
    {
        $offer = $this->offer();

        $this->client->request('POST', '/angebot/'.$offer->token(), ['offer_confirmation' => ['remark' => $text, '_token' => 'csrf-token']], server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('#offer_confirmation_remark_error');
        $this->assertNotConfirmed($offer);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function dirtyTexts(): iterable
    {
        yield 'a NUL' => ["Gruss\0 aus Thun"];
        yield 'not UTF-8' => ["Gruss \xFF"];
    }

    public function test_the_sixth_confirmation_within_an_hour_waits_and_keeps_the_text(): void
    {
        $last = $this->offer();
        for ($i = 1; $i <= 5; ++$i) {
            $this->client->submit($this->form($last, ['invoice_email' => 'keine-adresse']));
            self::assertResponseStatusCodeSame(422, 'A refused form costs nothing.');
        }
        for ($i = 1; $i <= 5; ++$i) {
            $this->client->submit($this->form($this->offer()));
            self::assertResponseStatusCodeSame(303, 'confirmation '.$i);
        }

        $page = $this->client->submit($this->form($last, ['remark' => 'Bitte per Post.']));

        self::assertResponseStatusCodeSame(429);
        $this->assertPersonal();
        self::assertMatchesRegularExpression('/^[1-9][0-9]*$/', (string) $this->client->getResponse()->headers->get('Retry-After'));
        self::assertSame('Zu viele Versuche. Bitte warte eine Stunde und versuch es dann nochmals.', $page->filter('.inquiry-form__summary')->text());
        self::assertSame('Bitte per Post.', $page->filter('#offer_confirmation_remark')->text());
        $this->assertNotConfirmed($last);
    }

    public function test_a_second_post_changes_nothing(): void
    {
        $offer = $this->offer();
        $form = $this->form($offer, ['remark' => 'Erste']);
        $this->client->submit($form);
        self::assertEmailCount(1);

        $form['offer_confirmation[remark]'] = 'Zweite';
        $this->client->submit($form);

        self::assertResponseRedirects('/angebot/'.$offer->token(), 303);
        self::assertEmailCount(0);
        self::assertSame(['remark' => 'Erste'], $this->answers($offer));
    }

    #[DataProvider('deaths')]
    public function test_a_link_that_died_while_the_page_was_open_gets_the_404_page(string $sql): void
    {
        $offer = $this->offer();
        $form = $this->form($offer);
        $this->connection->executeStatement($sql, ['offer' => $offer->id()]);

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(404);
        self::assertSelectorTextSame('h1', 'Dieser Link ist nicht mehr gültig');
        $this->assertNotConfirmed($offer);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function deaths(): iterable
    {
        yield 'replaced' => ['UPDATE crm_deal_offers SET replaced_at = sent_at WHERE id = :offer'];
        yield 'lost' => ["UPDATE crm_deals SET stage_code = 'lost', closed_at = now() WHERE id = (SELECT deal_id FROM crm_deal_offers WHERE id = :offer)"];
    }

    public function test_a_post_from_another_site_is_refused(): void
    {
        $offer = $this->offer();

        $this->client->request('POST', '/angebot/'.$offer->token(), ['offer_confirmation' => ['_token' => 'csrf-token']], server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        self::assertResponseStatusCodeSame(422);
        $this->assertNotConfirmed($offer);
    }

    public function test_a_failed_mail_does_not_undo_the_confirmation_and_is_logged_without_an_address(): void
    {
        $offer = $this->offer();
        $form = $this->form($offer);
        $dispatcher = self::getContainer()->get('event_dispatcher');
        self::assertInstanceOf(EventDispatcherInterface::class, $dispatcher);
        $dispatcher->addListener(MessageEvent::class, static function (): never {
            throw new TransportException('No mailbox verkauf@example.test.');
        });
        $log = tempnam(sys_get_temp_dir(), 'offer-mail-log-');
        self::assertIsString($log);
        $before = ini_set('error_log', $log);
        self::assertIsString($before);

        try {
            $this->client->submit($form);
        } finally {
            ini_set('error_log', $before);
            $written = (string) file_get_contents($log);
            unlink($log);
        }

        self::assertResponseRedirects('/angebot/'.$offer->token(), 303);
        self::assertSame('won', $this->stage($offer));
        self::assertStringContainsString('Deal '.$offer->deal()->id().': the mail about the confirmed offer failed', $written);
        self::assertStringNotContainsString('@example.test', $written);
        self::assertStringNotContainsString($offer->token(), $written);
    }

    public function test_the_form_links_to_the_privacy_page(): void
    {
        $this->client->request('GET', '/angebot/'.$this->offer()->token());
        $this->client->click($this->client->getCrawler()->filter('.inquiry-form__privacy a')->link());

        self::assertResponseIsSuccessful();
        self::assertSame('/datenschutz', $this->client->getRequest()->getPathInfo());
    }

    public function test_a_new_field_reaches_the_form_the_answers_the_entry_and_the_panel(): void
    {
        $seventh = new class implements ConfirmationField {
            public function key(): string
            {
                return 'test_field';
            }

            public function inputType(): string
            {
                return 'text';
            }

            public function maxLength(): int
            {
                return 50;
            }

            public function labelKey(): string
            {
                return 'offer.form.subject';
            }
        };
        self::getContainer()->set(OfferConfirmationFields::class, new OfferConfirmationFields([...OfferConfirmationField::cases(), $seventh]));
        $offer = $this->offer();

        $form = $this->form($offer, ['test_field' => 'Siebte Antwort']);
        self::assertSame('Betreff', $this->client->getCrawler()->filter('label[for="offer_confirmation_test_field"]')->text());
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(303);
        self::assertSame(['test_field' => 'Siebte Antwort'], $this->answers($offer));
        self::assertStringEndsWith("\nBetreff: Siebte Antwort", (string) $this->connection->fetchOne('SELECT body FROM crm_activities WHERE type_code = ?', [ActivityType::OFFER_CONFIRMED]));

        $this->logInAs(AdminRole::Editor);
        $this->client->request('GET', '/admin/crm/deals/'.$offer->deal()->id());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#angebot', 'Betreff: Siebte Antwort');
    }

    private function offer(): DealOffer
    {
        return DealOfferFactory::createOne([
            'deal' => DealFactory::new(['company' => CompanyFactory::new(['name' => 'Schloss Seeblick']), 'owner' => $this->sales])->inStage('offer'),
        ]);
    }

    /**
     * @param array<string, string> $answers
     */
    private function form(DealOffer $offer, array $answers = []): Form
    {
        $page = $this->client->request('GET', '/angebot/'.$offer->token());
        self::assertResponseIsSuccessful();
        $values = [];
        foreach ($answers as $field => $answer) {
            $values["offer_confirmation[{$field}]"] = $answer;
        }

        return $page->selectButton('Angebot bestätigen')->form($values);
    }

    private function stage(DealOffer $offer): string
    {
        return (string) $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$offer->deal()->id()]);
    }

    /**
     * @return array<string, string>|null null while nothing is confirmed
     */
    private function answers(DealOffer $offer): ?array
    {
        $json = $this->connection->fetchOne('SELECT confirmation FROM crm_deal_offers WHERE id = ? AND confirmed_at IS NOT NULL', [$offer->id()]);

        return \is_string($json) ? json_decode($json, true, flags: \JSON_THROW_ON_ERROR) : null;
    }

    private function assertNotConfirmed(DealOffer $offer): void
    {
        self::assertNull($this->answers($offer));
        self::assertNotSame('won', $this->stage($offer));
        self::assertEmailCount(0);
    }

    private function assertThanks(): void
    {
        self::assertResponseIsSuccessful();
        self::assertSelectorTextSame('h1', 'Vielen Dank!');
        self::assertSelectorTextContains('.offer-page__thanks', 'Dein Angebot ist bestätigt.');
        self::assertSelectorTextSame('.offer-page__venue', 'Schloss Seeblick');
        self::assertSelectorNotExists('main form');
        self::assertSelectorNotExists('.offer-page__until');
        $this->assertPersonal();
    }

    private function assertPersonal(): void
    {
        self::assertResponseHeaderSame('X-Robots-Tag', 'noindex, nofollow');
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }
}
