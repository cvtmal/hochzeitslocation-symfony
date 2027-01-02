<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Admin\Entity\AdminUser;
use App\Admin\ValueObject\AdminRole;
use App\Crm\Command\RecordContractCancellation;
use App\Crm\Entity\Deal;
use App\Crm\Exception\DealNotRenewable;
use App\Crm\Exception\StaleProperty;
use App\Crm\ValueObject\TaskKind;
use App\Factory\AdminUserFactory;
use App\Factory\DealFactory;
use App\Factory\RenewalFactory;
use App\Factory\TaskFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Kündigung erfassen» (#129, S41). Today is 2027-01-01 and the contract ends 45 days later. What a cancelled term
 * changes elsewhere is in SendRenewalNoticeTest, CreateRenewalTaskTest and ChangeContractTermTest.
 */
final class RecordContractCancellationTest extends KernelTestCase
{
    use BuildsContracts;
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase {
        setUp as private beginTransaction;
    }

    private const string END = '2027-02-15';
    private const string RECORDS = "SELECT id, contract_end_on, notice_sent_at IS NOT NULL AS noticed, to_char(cancelled_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') AS cancelled_at, cancelled_by_id FROM crm_renewals WHERE deal_id = ?";
    private const string DOWNGRADES = "SELECT title, due_on, assignee_id, created_by_id, done_at FROM crm_tasks WHERE deal_id = ? AND kind = 'downgrade'";

    protected function setUp(): void
    {
        self::mockTime('2027-01-01 10:00:00 UTC');
        $this->beginTransaction();
    }

    public function test_it_closes_the_open_tasks_and_writes_the_downgrade_for_the_end(): void
    {
        $owner = $this->staff();
        $deal = $this->deal(['owner' => $owner]);
        $record = RenewalFactory::new()->noticed()->create(['deal' => $deal, 'contractEndOn' => new \DateTimeImmutable(self::END)]);
        $invoice = TaskFactory::createOne(['deal' => $deal, 'kind' => TaskKind::RenewalInvoice]);
        $reminder = TaskFactory::createOne(['deal' => $deal, 'isRenewal' => true]);
        $command = $this->command($deal);

        $this->dispatch($command);

        self::assertSame([[
            'id' => $record->id(),
            'contract_end_on' => self::END,
            'noticed' => true,
            'cancelled_at' => '2027-01-01 10:00',
            'cancelled_by_id' => $command->actingUserId,
        ]], $this->connection->fetchAllAssociative(self::RECORDS, [$deal->id()]));
        self::assertSame(2, $this->rows('SELECT count(*) FROM crm_tasks WHERE id IN (?, ?) AND done_at IS NOT NULL', $invoice->id(), $reminder->id()));
        self::assertSame(
            [['title' => 'Paket zurückstufen', 'due_on' => self::END, 'assignee_id' => $owner->id(), 'created_by_id' => null, 'done_at' => null]],
            $this->connection->fetchAllAssociative(self::DOWNGRADES, [$deal->id()]),
        );
        self::assertSame(
            [['command' => RecordContractCancellation::class, 'changes' => ['contract_end_on' => self::END]]],
            $this->auditRows('deal', $deal->id()),
        );
    }

    public function test_without_a_notice_the_record_holds_the_cancellation_alone(): void
    {
        $companyOwner = $this->staff();
        $deal = $this->deal(['owner' => $this->staff(false)], location: ['owner' => $companyOwner]);
        $command = $this->command($deal);

        $this->dispatch($command);

        self::assertSame(
            [['id' => $command->id, 'contract_end_on' => self::END, 'noticed' => false, 'cancelled_at' => '2027-01-01 10:00', 'cancelled_by_id' => $command->actingUserId]],
            $this->connection->fetchAllAssociative(self::RECORDS, [$deal->id()]),
        );
        self::assertSame([$companyOwner->id()], $this->connection->fetchFirstColumn("SELECT assignee_id FROM crm_tasks WHERE deal_id = ? AND kind = 'downgrade'", [$deal->id()]));
    }

    public function test_on_a_deal_without_an_owner_the_downgrade_is_everybodys(): void
    {
        $deal = $this->deal(['owner' => null], location: ['owner' => $this->staff()]);

        $this->dispatch($this->command($deal));

        self::assertSame([null], array_column($this->connection->fetchAllAssociative(self::DOWNGRADES, [$deal->id()]), 'assignee_id'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function lateEnds(): iterable
    {
        yield 'after the deadline' => ['2027-01-20'];
        yield 'on the end date' => ['2027-01-01'];
    }

    #[DataProvider('lateEnds')]
    public function test_a_late_cancellation_counts(string $end): void
    {
        $deal = $this->deal(['contractEndOn' => new \DateTimeImmutable($end)]);

        $this->dispatch($this->command($deal, $end));

        self::assertSame([$end], $this->connection->fetchFirstColumn("SELECT due_on FROM crm_tasks WHERE deal_id = ? AND kind = 'downgrade'", [$deal->id()]));
    }

    public function test_recorded_twice_the_first_one_stays(): void
    {
        $deal = $this->deal();
        $first = $this->command($deal);
        $this->dispatch($first);
        self::mockTime('2027-01-02 10:00:00 UTC');

        $this->dispatch($this->command($deal));

        $records = $this->connection->fetchAllAssociative(self::RECORDS, [$deal->id()]);
        self::assertCount(1, $records);
        self::assertSame(['2027-01-01 10:00', $first->actingUserId], [$records[0]['cancelled_at'], $records[0]['cancelled_by_id']]);
        self::assertSame(1, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()));
    }

    public function test_an_open_downgrade_task_moves_to_the_end(): void
    {
        $deal = $this->deal();
        $open = TaskFactory::createOne(['deal' => $deal, 'kind' => TaskKind::Downgrade, 'dueOn' => new \DateTimeImmutable('2027-01-10')]);

        $this->dispatch($this->command($deal));

        self::assertSame([[$open->id(), self::END]], $this->connection->fetchAllNumeric('SELECT id, due_on FROM crm_tasks WHERE deal_id = ?', [$deal->id()]));
    }

    public function test_a_done_invoice_task_stays_as_it_was(): void
    {
        $deal = $this->deal();
        $done = TaskFactory::new()->done(new \DateTimeImmutable('2026-12-20 09:00:00 UTC'))->create(['deal' => $deal, 'kind' => TaskKind::RenewalInvoice]);

        $this->dispatch($this->command($deal));

        self::assertSame('2026-12-20 09:00', $this->connection->fetchOne("SELECT to_char(done_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI') FROM crm_tasks WHERE id = ?", [$done->id()]));
    }

    public function test_the_eintrag_keeps_its_package(): void
    {
        $deal = $this->deal();

        $this->dispatch($this->command($deal));

        self::assertSame('premium', $this->connection->fetchOne('SELECT package FROM venues WHERE id = ?', [$deal->venue()?->id()]));
    }

    public function test_an_end_that_changed_meanwhile_is_stale(): void
    {
        $deal = $this->deal();

        foreach (['2027-02-14', null] as $end) {
            self::assertSame('contract_term', $this->failure($this->command($deal, $end), StaleProperty::class)->field);
        }
        $this->assertNothingWritten($deal);
    }

    public function test_only_a_running_contract_that_ends_soon_can_be_cancelled(): void
    {
        $renewed = $this->deal();
        DealFactory::createOne(['renewedFrom' => $renewed]);

        foreach ([
            $this->deal(stage: 'offer'),
            $this->deal(stage: 'lost'),
            $this->deal(['contractEndOn' => null]),
            $this->deal(['contractEndOn' => new \DateTimeImmutable('2026-12-31')]),
            $this->deal(['contractEndOn' => new \DateTimeImmutable('2027-03-03')]),
            $renewed,
        ] as $deal) {
            $this->failure($this->command($deal, $deal->contractEndOn()?->format('Y-m-d') ?? self::END), DealNotRenewable::class);
            $this->assertNothingWritten($deal);
        }
    }

    public function test_a_contract_whose_eintrag_has_another_package_cannot_be_cancelled(): void
    {
        $deal = $this->deal(onVenue: Package::Free);

        $this->failure($this->command($deal), DealNotRenewable::class);

        $this->assertNothingWritten($deal);
    }

    private function staff(bool $active = true): AdminUser
    {
        $user = AdminUserFactory::createOne(['role' => AdminRole::Editor]);
        if (!$active) {
            $this->connection->executeStatement('UPDATE admin_users SET is_active = false WHERE id = ?', [$user->id()]);
            $this->em->refresh($user);
        }

        return $user;
    }

    /**
     * @param array<string, mixed> $attributes
     * @param array<string, mixed> $location
     */
    private function deal(array $attributes = [], string $stage = 'won', Package $onVenue = Package::Premium, array $location = []): Deal
    {
        return $this->contract(null, self::END, $attributes + ['owner' => $this->staff()], $stage, $onVenue, location: $location);
    }

    private function command(Deal $deal, ?string $end = self::END): RecordContractCancellation
    {
        return new RecordContractCancellation(EntityId::generate(), $deal->id(), null === $end ? null : new \DateTimeImmutable($end), $this->staff()->id());
    }

    private function assertNothingWritten(Deal $deal): void
    {
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_renewals WHERE deal_id = ?', $deal->id()));
        self::assertSame(0, $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()));
    }
}
