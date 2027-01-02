<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Command\SendRenewalNotice;
use App\Crm\Entity\Contact;
use App\Crm\Entity\Deal;
use App\Crm\Exception\ContactOfAnotherCompany;
use App\Crm\Exception\DealNotRenewable;
use App\Crm\Exception\NoEmailAddress;
use App\Crm\Exception\NoTaskAssignee;
use App\Crm\Exception\StaleProperty;
use App\Crm\ValueObject\EmailStatus;
use App\Factory\AdminUserFactory;
use App\Factory\ContactFactory;
use App\Factory\DealFactory;
use App\Factory\RenewalFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Mime\Email;
use Zenstruck\Foundry\Test\Factories;

/**
 * `SendRenewalNotice` through the real bus and mailer (#127, S41). Today is 2027-01-01 and the contract ends 45 days
 * later. A mail that fails is in `RenewalNoticeDeliveryFailureTest`.
 */
final class SendRenewalNoticeTest extends KernelTestCase
{
    use BuildsContracts;
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase {
        setUp as private beginTransaction;
    }

    private const string END = '2027-02-15';
    private const string TASKS = 'SELECT t.title, t.due_on, t.kind, t.assignee_id, t.created_by_id, t.done_at IS NOT NULL AS done FROM crm_tasks t WHERE t.deal_id = ? ORDER BY t.created_at, t.id';

    protected function setUp(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $this->beginTransaction();
    }

    public function test_the_notice_is_mailed_recorded_and_gives_an_admin_one_task(): void
    {
        $admin = $this->admin();
        $deal = $this->deal(owner: AdminUserFactory::createOne());
        $command = $this->command($deal, $this->contact($deal), 150000);

        self::assertSame(EmailStatus::Sent, $this->dispatch($command));

        $mail = $this->mail();
        self::assertSame('Verlängerung für Laura', $mail->getSubject());
        $html = (string) $mail->getHtmlBody();
        self::assertStringContainsString('Guten Tag Laura', $html);
        self::assertStringContainsString("Preis: CHF 1'500", html_entity_decode($html, \ENT_QUOTES));
        self::assertStringNotContainsString('{cont', $html);

        self::assertSame([[
            'id' => $command->id,
            'contract_end_on' => self::END,
            'sent_at' => '2027-01-01 10:00',
            'notice_sent_by_id' => $command->actingUserId,
            'notice_recipient_name' => 'Laura Meier',
            'notice_recipient_email' => 'laura@seeblick.example',
            'next_amount_rappen' => 150000,
            'cancelled_at' => null,
        ]], $this->connection->fetchAllAssociative("SELECT id, contract_end_on, to_char(notice_sent_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') AS sent_at, notice_sent_by_id, notice_recipient_name, notice_recipient_email, next_amount_rappen, cancelled_at FROM crm_renewals WHERE deal_id = ?", [$deal->id()]));

        $tasks = $this->connection->fetchAllAssociative(self::TASKS, [$deal->id()]);
        self::assertCount(1, $tasks);
        self::assertSame(['title' => "Rechnung für Verlängerung: CHF 1'500 zzgl. MwSt.", 'due_on' => '2027-01-16', 'kind' => 'renewal_invoice', 'assignee_id' => $admin, 'created_by_id' => null, 'done' => false], $tasks[0]);

        self::assertSame(
            [['command' => SendRenewalNotice::class, 'changes' => ['amount_rappen' => 150000, 'contract_end_on' => self::END]]],
            $this->auditRows('deal', $deal->id()),
        );
        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_activities a JOIN crm_activity_deals ad ON ad.activity_id = a.id WHERE a.type_code = 'email_sent' AND ad.deal_id = ?", $deal->id()));
        self::assertSame(120000, $this->rows('SELECT amount_rappen FROM crm_deals WHERE id = ?', $deal->id()), 'The price of the running term stays.');
    }

    public function test_a_passed_deadline_makes_the_task_due_today(): void
    {
        $this->admin();
        $deal = $this->deal('2027-01-20');

        $this->dispatch($this->command($deal, $this->contact($deal), end: '2027-01-20'));

        self::assertSame('2027-01-01', $this->connection->fetchOne('SELECT due_on FROM crm_tasks WHERE deal_id = ?', [$deal->id()]));
    }

    public function test_sent_again_it_changes_the_record_and_the_open_task(): void
    {
        $this->admin();
        $deal = $this->deal();
        $contact = $this->contact($deal);

        $this->dispatch($this->command($deal, $contact, 150000));
        $this->dispatch($this->command($deal, $contact, 180000));

        self::assertSame([180000], $this->connection->fetchFirstColumn('SELECT next_amount_rappen FROM crm_renewals WHERE deal_id = ?', [$deal->id()]));
        self::assertSame(["Rechnung für Verlängerung: CHF 1'800 zzgl. MwSt."], $this->connection->fetchFirstColumn('SELECT title FROM crm_tasks WHERE deal_id = ?', [$deal->id()]));
        self::assertEmailCount(2);
    }

    public function test_sent_again_after_the_task_is_done_it_writes_no_second_one(): void
    {
        $this->admin();
        $deal = $this->deal();
        $contact = $this->contact($deal);
        $this->dispatch($this->command($deal, $contact, 150000));
        $this->connection->executeStatement('UPDATE crm_tasks SET done_at = now() WHERE deal_id = ?', [$deal->id()]);
        $this->em->clear();

        $this->dispatch($this->command($deal, $contact, 180000));

        $tasks = $this->connection->fetchAllAssociative(self::TASKS, [$deal->id()]);
        self::assertCount(1, $tasks);
        self::assertTrue($tasks[0]['done']);
        self::assertStringEndsWith("1'500 zzgl. MwSt.", (string) $tasks[0]['title']);
    }

    public function test_the_notice_of_an_earlier_term_stays_and_the_next_term_gets_its_own(): void
    {
        $this->admin();
        $deal = $this->deal();
        RenewalFactory::new()->noticed(130000)->create(['deal' => $deal, 'contractEndOn' => new \DateTimeImmutable('2026-02-15')]);

        $this->dispatch($this->command($deal, $this->contact($deal), 150000));

        self::assertSame([130000, 150000], $this->connection->fetchFirstColumn('SELECT next_amount_rappen FROM crm_renewals WHERE deal_id = ? ORDER BY contract_end_on', [$deal->id()]));
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()));
    }

    public function test_only_a_running_contract_that_ends_soon_gets_a_notice(): void
    {
        $this->admin();
        $renewed = $this->deal();
        DealFactory::createOne(['renewedFrom' => $renewed]);

        foreach ([$this->deal(stage: 'offer'), $this->deal(stage: 'lost'), $this->deal(null), $this->deal('2026-12-31'), $this->deal('2027-03-03'), $renewed] as $deal) {
            $end = $deal->contractEndOn()?->format('Y-m-d') ?? self::END;
            $this->failure($this->command($deal, $this->contact($deal), end: $end), DealNotRenewable::class);
            $this->assertNothingHappened($deal);
        }
    }

    public function test_a_contract_whose_eintrag_has_another_package_gets_no_notice(): void
    {
        $this->admin();
        $deal = $this->deal(onVenue: Package::Free);

        $this->failure($this->command($deal, $this->contact($deal)), DealNotRenewable::class);

        $this->assertNothingHappened($deal);
    }

    public function test_a_cancelled_term_gets_no_notice(): void
    {
        $this->admin();
        $deal = $this->deal();
        RenewalFactory::new()->cancelled()->create(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);

        $this->failure($this->command($deal, $this->contact($deal)), DealNotRenewable::class);

        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_renewals WHERE deal_id = ? AND notice_sent_at IS NOT NULL', $deal->id()));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()));
        self::assertEmailCount(0);
    }

    public function test_the_first_notice_of_a_row_without_one_writes_the_task(): void
    {
        $this->admin();
        $deal = $this->deal();
        RenewalFactory::createOne(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);

        $this->dispatch($this->command($deal, $this->contact($deal), 150000));

        self::assertSame([150000], $this->connection->fetchFirstColumn('SELECT next_amount_rappen FROM crm_renewals WHERE deal_id = ?', [$deal->id()]));
        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_tasks WHERE deal_id = ? AND kind = 'renewal_invoice'", $deal->id()));
    }

    public function test_a_text_filled_for_another_end_is_stale(): void
    {
        $this->admin();
        $deal = $this->deal();
        $contact = $this->contact($deal);

        foreach (['2027-02-14', null] as $end) {
            self::assertSame('contract_term', $this->failure($this->command($deal, $contact, end: $end), StaleProperty::class)->field);
        }
        $this->assertNothingHappened($deal);
    }

    public function test_the_recipient_is_a_contact_of_the_location_with_an_address(): void
    {
        $this->admin();
        $deal = $this->deal();

        $this->failure($this->command($deal, ContactFactory::createOne()), ContactOfAnotherCompany::class);
        $this->failure($this->command($deal, $this->contact($deal, null)), NoEmailAddress::class);
        $this->assertNothingHappened($deal);
    }

    public function test_on_a_deal_without_an_owner_the_task_is_everybodys(): void
    {
        $deal = $this->deal();

        self::assertSame(EmailStatus::Sent, $this->dispatch($this->command($deal, $this->contact($deal))));

        self::assertSame([null], $this->connection->fetchFirstColumn("SELECT assignee_id FROM crm_tasks WHERE deal_id = ? AND kind = 'renewal_invoice'", [$deal->id()]));
    }

    public function test_without_an_active_admin_no_mail_goes(): void
    {
        $deal = $this->deal(owner: AdminUserFactory::createOne());

        $this->failure($this->command($deal, $this->contact($deal)), NoTaskAssignee::class);
        $this->assertNothingHappened($deal);
    }

    private function admin(): string
    {
        return AdminUserFactory::createOne(['role' => AdminRole::Admin])->id();
    }

    private function deal(?string $end = self::END, string $stage = 'won', Package $onVenue = Package::Premium, ?AdminUser $owner = null): Deal
    {
        return $this->contract(null, $end, ['amountRappen' => 120000, 'owner' => $owner], $stage, $onVenue);
    }

    private function contact(Deal $deal, ?string $email = 'laura@seeblick.example'): Contact
    {
        return ContactFactory::createOne(['company' => $deal->company(), 'firstName' => 'Laura', 'lastName' => 'Meier', 'email' => $email]);
    }

    private function command(Deal $deal, Contact $contact, int $amount = 120000, ?string $end = self::END): SendRenewalNotice
    {
        return new SendRenewalNotice(
            EntityId::generate(),
            $deal->id(),
            $contact->id(),
            'Verlängerung für {contact.first_name}',
            "Guten Tag {contact.first_name}\n\nPreis: {contract.price}",
            $amount,
            null === $end ? null : new \DateTimeImmutable($end),
            AdminUserFactory::createOne(['role' => AdminRole::Editor])->id(),
        );
    }

    private function mail(): Email
    {
        $mail = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $mail);

        return $mail;
    }

    private function assertNothingHappened(Deal $deal): void
    {
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_renewals WHERE deal_id = ?', $deal->id()));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()));
        self::assertEmailCount(0);
    }
}
