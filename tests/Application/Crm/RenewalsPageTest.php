<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Contact;
use App\Crm\Entity\Deal;
use App\Factory\AdminUserFactory;
use App\Factory\ContactFactory;
use App\Tests\Integration\Crm\BuildsContracts;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Verlängerungen» and «Hinweis senden» (#127, S41), as a Mitarbeiter. Which contracts are listed is
 * `RenewalListQueryTest`'s, what the handler refuses `SendRenewalNoticeTest`'s.
 */
final class RenewalsPageTest extends WebTestCase
{
    use AdminSession;
    use BuildsContracts;
    use ClockSensitiveTrait;
    use Factories;

    private const string LIST = '/admin/crm/deals/verlaengerungen';

    public function test_anonymous_is_sent_to_the_login(): void
    {
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, self::LIST, server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

            self::assertResponseRedirects('/admin/login');
        }
    }

    public function test_a_notice_with_a_changed_price_is_mailed_listed_and_gives_an_admin_one_task(): void
    {
        $this->start();
        $deal = $this->deal('Seeblick Events');
        $this->contact($deal, 'Nina');

        $page = $this->page();
        self::assertSame('Verlängerungen 1', $page->filter('h1')->text());
        self::assertSame(['Seeblick Events Premium 2026', 'Premium', '15.02.2027', '16.01.2027', 'Noch nicht gesendet'], $this->row($page));
        self::assertStringNotContainsString('CHF', $page->filter('main')->html());
        self::assertSame(['Hinweis senden für Seeblick Events'], $page->filter('#renewals tbody a[href*="?deal="]')->extract(['aria-label']));
        self::assertCount(0, $page->filter('dialog#renewal-notice'));

        $page = $this->client->click($page->filter('#renewals tbody a[href*="?deal="]')->link());
        self::assertCount(1, $page->filter('dialog#renewal-notice[data-dialog-open]'));
        $form = $page->filter('#renewal-notice-form')->form();
        self::assertSame("1'200", $form->getValues()['renewal_notice[price]']);
        $body = $form->getValues()['renewal_notice[body]'];
        self::assertStringContainsString('Guten Tag Nina', $body);
        self::assertStringContainsString('{contract.price}', $body);

        $form['renewal_notice[price]'] = "1'500";
        $this->client->submit($form);

        self::assertResponseRedirects(self::LIST, 303);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        $html = html_entity_decode((string) $mail->getHtmlBody(), \ENT_QUOTES);
        foreach (['endet am 15.02.2027', '12 Monate, vom 15.02.2027 bis 15.02.2028', "CHF 1'500 zzgl. MwSt.", 'Kündbar bis: 16.01.2027'] as $text) {
            self::assertStringContainsString($text, $html);
        }
        self::assertStringNotContainsString("1'200", $html);
        self::assertSame(["Rechnung für Verlängerung: CHF 1'500 zzgl. MwSt."], $this->tasks($deal));

        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Der Hinweis ist gesendet.');
        self::assertSame('01.01.2027 an Nina Keller', $this->row($page)[4]);
        self::assertSame(['Erneut senden'], $page->filter('#renewals tbody a[href*="?deal="]')->extract(['_text']));

        $form = $this->page($this->url($deal))->filter('#renewal-notice-form')->form();
        self::assertSame("1'500", $form->getValues()['renewal_notice[price]'], 'Sent again, it offers what was sent.');
        $this->client->submit($form);
        self::assertCount(1, $this->tasks($deal));
    }

    public function test_an_empty_price_comes_back_open_with_the_text(): void
    {
        $this->start();
        $deal = $this->deal('Seeblick Events');
        $this->contact($deal, 'Nina');

        $page = $this->client->submit($this->page($this->url($deal))->filter('#renewal-notice-form')->form(['renewal_notice[price]' => '', 'renewal_notice[body]' => 'Mein Text']));

        self::assertResponseStatusCodeSame(422);
        self::assertCount(1, $page->filter('dialog#renewal-notice[data-dialog-open]'));
        self::assertSame('Mein Text', $page->filter('#renewal-notice-form textarea')->text());
        self::assertSame('true', $page->filter('#renewal_notice_price')->attr('aria-invalid'));
        self::assertSame([], $this->tasks($deal));
        self::assertEmailCount(0);
    }

    public function test_with_several_contacts_the_greeting_names_the_chosen_one(): void
    {
        $this->start();
        $deal = $this->deal('Seeblick Events');
        $this->contact($deal, 'Nina');
        $chosen = $this->contact($deal, 'Laura');

        $form = $this->page($this->url($deal))->filter('#renewal-notice-form')->form();
        self::assertSame('', $form->getValues()['renewal_notice[contact]']);
        $this->client->submit($form, ['renewal_notice[contact]' => $chosen->id()]);

        self::assertResponseRedirects(self::LIST, 303);
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertStringContainsString('Guten Tag Laura', (string) $mail->getHtmlBody());
    }

    public function test_without_a_contact_with_an_address_there_is_a_link_instead_of_the_button(): void
    {
        $this->start();
        $deal = $this->deal('Seeblick Events');

        $page = $this->page($this->url($deal));

        self::assertCount(0, $page->filter('#renewals tbody a[href*="?deal="], dialog#renewal-notice'));
        $link = $page->selectLink('Kontakt mit E-Mail-Adresse fehlt');
        self::assertSame('/admin/crm/locations/'.$deal->company()->id().'#kontakte', $link->attr('href'));
    }

    public function test_an_end_that_changed_meanwhile_sends_nothing(): void
    {
        $this->start();
        $deal = $this->deal('Seeblick Events');
        $this->contact($deal, 'Nina');
        $form = $this->page($this->url($deal))->filter('#renewal-notice-form')->form();

        $this->connection->executeStatement("UPDATE crm_deals SET contract_end_on = '2027-02-20' WHERE id = ?", [$deal->id()]);
        $this->client->submit($form);
        self::assertResponseRedirects(self::LIST, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Die Laufzeit wurde inzwischen geändert.');

        $this->connection->executeStatement("UPDATE crm_deals SET contract_end_on = '2028-02-20' WHERE id = ?", [$deal->id()]);
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Dieser Vertrag verlängert sich nicht oder steht nicht mehr in der Liste.');
        self::assertSame([], $this->tasks($deal));
    }

    public function test_a_contract_whose_eintrag_has_another_package_says_so_and_has_no_action(): void
    {
        $this->start();
        $deal = $this->deal('Seeblick Events', onVenue: Package::Free);
        $this->contact($deal, 'Nina');

        foreach ([self::LIST, $this->url($deal), self::LIST.'?kuendigung='.$deal->id()] as $url) {
            $page = $this->page($url);

            self::assertSame('Verlängert sich nicht: Der Eintrag hat dieses Paket nicht.', $page->filter('#renewals tbody .table__actions')->text(), $url);
            self::assertCount(0, $page->filter('#renewals tbody .table__actions a, #renewals tbody .table__actions button'), $url);
            self::assertCount(0, $page->filter('dialog#renewal-notice, dialog#renewal-cancel'), $url);
        }
    }

    public function test_a_contract_that_ends_later_is_not_there(): void
    {
        $this->start();
        $deal = $this->deal('Waldhaus GmbH', '2027-03-03');
        $this->contact($deal, 'Nina');

        foreach ([$this->url($deal), self::LIST.'?deal[]=x'] as $url) {
            $page = $this->page($url);

            self::assertStringContainsString('In den nächsten 60 Tagen endet kein Vertrag.', $page->filter('main')->text());
            self::assertCount(0, $page->filter('dialog#renewal-notice'));
        }
    }

    #[TestWith(['/admin/crm/deals'])]
    #[TestWith(['/admin/crm/deals?ansicht=liste'])]
    public function test_the_deal_pages_link_to_the_list(string $url): void
    {
        $this->start();

        self::assertSame(['Verlängerungen'], $this->page($url)->filter('.deal-header__actions a[href="'.self::LIST.'"]')->extract(['_text']));
    }

    /**
     * 2027-01-01, a Mitarbeiter at work, and the admin who gets the task.
     */
    private function start(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $this->logInAs(AdminRole::Editor);
    }

    private function deal(string $company, string $end = '2027-02-15', Package $onVenue = Package::Premium): Deal
    {
        return $this->contract('2026-02-15', $end, ['name' => 'Premium 2026', 'amountRappen' => 120000, 'owner' => null], onVenue: $onVenue, location: ['name' => $company]);
    }

    private function contact(Deal $deal, string $firstName): Contact
    {
        return ContactFactory::createOne(['company' => $deal->company(), 'firstName' => $firstName, 'lastName' => 'Keller', 'email' => strtolower($firstName).'@seeblick.example']);
    }

    private function url(Deal $deal): string
    {
        return self::LIST.'?deal='.$deal->id();
    }

    private function page(string $url = self::LIST): Crawler
    {
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $page;
    }

    /**
     * @return list<string> the one row's cells without the action
     */
    private function row(Crawler $page): array
    {
        return \array_slice($page->filter('#renewals tbody tr td')->each(static fn (Crawler $cell): string => $cell->text()), 0, 5);
    }

    /**
     * @return list<string>
     */
    private function tasks(Deal $deal): array
    {
        return array_map(strval(...), $this->connection->fetchFirstColumn("SELECT title FROM crm_tasks WHERE deal_id = ? AND kind = 'renewal_invoice'", [$deal->id()]));
    }
}
