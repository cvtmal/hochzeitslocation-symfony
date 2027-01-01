<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Deal;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\RenewalFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Kündigung erfassen» on «Verlängerungen» (#129, S41), as a Mitarbeiter. What the handler writes and refuses is
 * `RecordContractCancellationTest`'s.
 */
final class ContractCancellationTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;
    use ForgedPosts;

    private const string LIST = '/admin/crm/deals/verlaengerungen';

    public function test_anonymous_is_sent_to_the_login(): void
    {
        $this->client->request('POST', '/admin/crm/deals/'.$this->deal()->id().'/kuendigung', server: ['HTTP_SEC_FETCH_SITE' => 'same-origin']);

        self::assertResponseRedirects('/admin/login');
    }

    public function test_a_cancellation_is_recorded_and_the_row_shows_its_day(): void
    {
        $this->start();
        $deal = $this->deal();
        ContactFactory::createOne(['company' => $deal->company()]);

        $button = $this->page()->filter('#renewals tbody a[href*="?kuendigung="]');
        self::assertSame(['Kündigung erfassen für Seeblick Events'], $button->extract(['aria-label']));
        $page = $this->client->click($button->link());
        $dialog = $page->filter('dialog#renewal-cancel[data-dialog-open]');
        self::assertCount(1, $dialog);
        self::assertStringContainsString('Seeblick Events hat auf den 15.02.2027 gekündigt.', $dialog->text());
        self::assertCount(0, $page->filter('dialog#renewal-notice'));

        $this->client->submit($page->filter('#renewal-cancel-form')->form());

        self::assertResponseRedirects(self::LIST, 303);
        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Die Kündigung ist erfasst.');
        self::assertSame('Gekündigt am 01.01.2027', $page->filter('#renewals tbody td')->eq(3)->text());
        self::assertCount(0, $page->filter('#renewals tbody .table__actions a, #renewals tbody .table__actions button'));
        self::assertStringNotContainsString('CHF', $page->filter('main')->html());
        self::assertSame([['Paket zurückstufen', '2027-02-15']], $this->connection->fetchAllNumeric('SELECT title, due_on FROM crm_tasks WHERE deal_id = ?', [$deal->id()]));
    }

    public function test_a_row_without_a_recipient_has_the_button(): void
    {
        $this->start();
        $this->deal();

        $page = $this->page();

        self::assertCount(1, $page->selectLink('Kontakt mit E-Mail-Adresse fehlt'));
        self::assertCount(1, $page->filter('#renewals tbody a[href*="?kuendigung="]'));
    }

    public function test_a_cancelled_row_and_an_unreadable_address_open_no_dialog(): void
    {
        $this->start();
        $deal = $this->deal();
        ContactFactory::createOne(['company' => $deal->company()]);
        RenewalFactory::new()->cancelled()->create(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);

        foreach (['?kuendigung='.$deal->id(), '?deal='.$deal->id(), '?kuendigung[]=x'] as $query) {
            self::assertCount(0, $this->page(self::LIST.$query)->filter('dialog#renewal-cancel, dialog#renewal-notice'), $query);
        }
    }

    public function test_an_end_that_changed_meanwhile_or_is_no_date_writes_nothing(): void
    {
        $this->start();
        $deal = $this->deal();
        $form = $this->page(self::LIST.'?kuendigung='.$deal->id())->filter('#renewal-cancel-form')->form();
        $this->connection->executeStatement("UPDATE crm_deals SET contract_end_on = '2027-02-20' WHERE id = ?", [$deal->id()]);

        $this->client->submit($form);

        self::assertResponseRedirects(self::LIST, 303);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Die Kündigung wurde nicht erfasst.');

        $this->client->submit($form, ['end' => 'morgen']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.toast', 'Das hat nicht geklappt.');
        $this->assertNothingWritten($deal);
    }

    /**
     * @param array<string, string> $fields
     * @param array<string, string> $server
     */
    #[DataProvider('forgedPosts')]
    public function test_a_forged_post_changes_nothing(array $fields, array $server): void
    {
        $this->start();
        $deal = $this->deal();

        $this->client->request('POST', '/admin/crm/deals/'.$deal->id().'/kuendigung', $fields + ['end' => '2027-02-15'], server: $server);

        $this->assertNothingWritten($deal);
    }

    /**
     * 2027-01-01, a Mitarbeiter at work, and the admin who gets the task of a deal without an owner.
     */
    private function start(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $this->logInAs(AdminRole::Editor);
    }

    private function deal(): Deal
    {
        return DealFactory::new()->inStage('won')->create([
            'name' => 'Premium 2026',
            'company' => CompanyFactory::createOne(['name' => 'Seeblick Events']),
            'package' => Package::Premium,
            'amountRappen' => 120000,
            'contractStartOn' => new \DateTimeImmutable('2026-02-15'),
            'contractEndOn' => new \DateTimeImmutable('2027-02-15'),
        ]);
    }

    private function page(string $url = self::LIST): Crawler
    {
        $page = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $page;
    }

    private function assertNothingWritten(Deal $deal): void
    {
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_renewals WHERE deal_id = ?', [$deal->id()]));
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', [$deal->id()]));
    }
}
