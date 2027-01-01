<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Command\CreateRenewalTask;
use App\Crm\Command\RollContract;
use App\Crm\Entity\Deal;
use App\Crm\Entity\Task;
use App\Crm\ReadModel\InvoicePrefillQuery;
use App\Crm\ReadModel\RenewalsQuery;
use App\Crm\ValueObject\TaskKind;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\RenewalFactory;
use App\Factory\TaskFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * The roll of S41: whose term moves on, by how much, and what follows it. Today is 2028-01-01 unless a test says so.
 */
final class RollContractTest extends KernelTestCase
{
    use BuildsContracts;
    use ClockSensitiveTrait;
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase {
        setUp as private beginTransaction;
    }

    protected function setUp(): void
    {
        self::mockTime('2028-01-01 02:15:00 UTC');
        $this->beginTransaction();
    }

    /**
     * @return iterable<string, array{string, ?string, string, string}>
     */
    public static function terms(): iterable
    {
        // Today, the term, its next end. The next start is the old end.
        yield '12 months, on the end date' => ['2028-01-01', '2027-01-01', '2028-01-01', '2029-01-01'];
        yield '13 months, on the end date' => ['2028-02-01', '2027-01-01', '2028-02-01', '2029-03-01'];
        yield 'an older term that ends on its last day' => ['2027-12-31', '2027-01-01', '2027-12-31', '2028-12-31'];
        yield 'no start counts as a year' => ['2028-01-01', null, '2028-01-01', '2029-01-01'];
        yield 'a missed night' => ['2028-01-03', '2027-01-01', '2028-01-01', '2029-01-01'];
    }

    #[DataProvider('terms')]
    public function test_a_contract_moves_on_by_its_length(string $today, ?string $start, string $end, string $nextEnd): void
    {
        self::mockTime($today.' 02:15:00 UTC');
        $deal = $this->contract($start, $end);

        self::assertSame([$deal->id()], $this->toRoll());
        self::assertTrue($this->dispatch(new RollContract($deal->id())));

        self::assertSame([$end, $nextEnd], $this->termOf($deal));
        self::assertSame('customer', $this->connection->fetchOne('SELECT stage FROM crm_companies WHERE id = ?', [$deal->company()->id()]));
        self::assertSame([['command' => RollContract::class, 'changes' => ['action' => 'rolled']]], $this->auditRows('deal', $deal->id()));
    }

    public function test_one_run_catches_up_and_a_second_changes_nothing(): void
    {
        $deal = $this->contract('2025-01-01', '2026-01-01');

        self::assertTrue($this->dispatch(new RollContract($deal->id())));
        self::assertSame(['2028-01-01', '2029-01-01'], $this->termOf($deal));

        self::assertSame([], $this->toRoll());
        self::assertFalse($this->dispatch(new RollContract($deal->id())));
        self::assertSame(['2028-01-01', '2029-01-01'], $this->termOf($deal));
    }

    /**
     * @return iterable<string, array{\Closure(self): Deal}>
     */
    public static function leftAlone(): iterable
    {
        yield 'cancelled' => [static function (self $test): Deal {
            $deal = $test->contract('2027-01-01', '2028-01-01');
            RenewalFactory::new()->cancelled()->create(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);

            return $deal;
        }];
        yield 'ends tomorrow' => [static fn (self $test): Deal => $test->contract('2027-01-02', '2028-01-02')];
        yield 'another package on the Eintrag' => [static fn (self $test): Deal => $test->contract('2027-01-01', '2028-01-01', onVenue: Package::Free)];
        yield 'a deal without a package' => [static fn (self $test): Deal => $test->contract('2027-01-01', '2028-01-01', ['package' => null])];
        yield 'another Eintrag on the Location' => [static fn (self $test): Deal => $test->contract('2027-01-01', '2028-01-01', ['venue' => VenueFactory::new()->withoutLocation(null)->package(Package::Premium)->create()])];
        yield 'no Eintrag' => [static fn (self $test): Deal => $test->contract('2027-01-01', '2028-01-01', ['venue' => null])];
        yield 'renewed by a later deal' => [static function (self $test): Deal {
            $deal = $test->contract('2027-01-01', '2028-01-01');
            DealFactory::createOne(['renewedFrom' => $deal, 'company' => $deal->company()]);

            return $deal;
        }];
        yield 'a later won contract on the same Eintrag' => [static function (self $test): Deal {
            $deal = $test->contract('2027-01-01', '2028-01-01');
            $test->contract('2028-01-01', '2029-01-01', ['company' => $deal->company(), 'venue' => $deal->venue()]);

            return $deal;
        }];
        yield 'open' => [static fn (self $test): Deal => $test->contract('2027-01-01', '2028-01-01', stage: 'offer')];
        yield 'lost' => [static fn (self $test): Deal => $test->contract('2027-01-01', '2028-01-01', stage: 'lost')];
        yield 'no end' => [static fn (self $test): Deal => $test->contract('2027-01-01', null)];
    }

    /**
     * @param \Closure(self): Deal $build
     */
    #[DataProvider('leftAlone')]
    public function test_every_other_deal_is_left_alone(\Closure $build): void
    {
        $deal = $build($this);
        $term = $this->termOf($deal);

        self::assertSame([], $this->toRoll());
        self::assertFalse($this->dispatch(new RollContract($deal->id())));

        self::assertSame($term, $this->termOf($deal));
    }

    public function test_of_two_ended_contracts_on_one_eintrag_only_the_later_one_rolls(): void
    {
        $older = $this->contract('2026-01-01', '2027-01-01');
        $later = $this->contract('2027-01-01', '2028-01-01', ['company' => $older->company(), 'venue' => $older->venue()]);

        self::assertSame([$later->id()], $this->toRoll());
        self::assertFalse($this->dispatch(new RollContract($older->id())));
        self::assertTrue($this->dispatch(new RollContract($later->id())));

        self::assertSame(['2026-01-01', '2027-01-01'], $this->termOf($older));
        self::assertSame(['2028-01-01', '2029-01-01'], $this->termOf($later));
    }

    public function test_a_shorter_premium_rolls_beside_a_standard_the_eintrag_no_longer_carries(): void
    {
        $premium = $this->contract('2027-07-01', '2028-01-01');
        $standard = $this->contract('2026-12-02', '2028-12-02', ['company' => $premium->company(), 'venue' => $premium->venue(), 'package' => Package::Standard]);

        self::assertSame([$premium->id()], $this->toRoll());
        self::assertTrue($this->dispatch(new RollContract($premium->id())));
        self::assertSame(['2028-01-01', '2028-07-01'], $this->termOf($premium));

        self::mockTime('2028-12-02 02:15:00 UTC');
        self::assertSame([$premium->id()], $this->toRoll());
        self::assertFalse($this->dispatch(new RollContract($standard->id())));
        self::assertSame(['2026-12-02', '2028-12-02'], $this->termOf($standard));
    }

    public function test_of_two_contracts_with_the_same_end_only_the_newer_deal_rolls(): void
    {
        $older = $this->contract('2027-01-01', '2028-01-01');
        $newer = $this->contract('2027-07-01', '2028-01-01', ['company' => $older->company(), 'venue' => $older->venue()]);

        self::assertSame([$newer->id()], $this->toRoll());
        self::assertFalse($this->dispatch(new RollContract($older->id())));
        self::assertTrue($this->dispatch(new RollContract($newer->id())));
    }

    public function test_a_later_deal_that_is_no_running_contract_replaces_nothing(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01');
        $sameEintrag = ['company' => $deal->company(), 'venue' => $deal->venue()];
        $this->contract('2028-01-01', '2029-01-01', $sameEintrag, 'offer');
        $this->contract('2028-01-01', '2029-01-01', $sameEintrag, 'lost');
        $this->contract('2028-01-01', null, $sameEintrag);
        // Won by a Location that has given the Eintrag away since.
        $this->contract('2028-01-01', '2029-01-01', ['company' => CompanyFactory::createOne(), 'venue' => $deal->venue()]);

        self::assertSame([$deal->id()], $this->toRoll());
        self::assertTrue($this->dispatch(new RollContract($deal->id())));
    }

    public function test_a_cancellation_of_an_earlier_term_does_not_stop_it(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01');
        RenewalFactory::new()->cancelled()->create(['deal' => $deal, 'contractEndOn' => new \DateTimeImmutable('2027-01-01')]);

        self::assertSame([$deal->id()], $this->toRoll());
        self::assertTrue($this->dispatch(new RollContract($deal->id())));
    }

    public function test_a_granted_package_of_the_same_name_rolls(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01', granted: true);

        self::assertSame([$deal->id()], $this->toRoll());
        self::assertTrue($this->dispatch(new RollContract($deal->id())));
    }

    public function test_price_package_and_the_record_of_the_term_stay(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01', ['amountRappen' => 120000]);
        RenewalFactory::new()->noticed(150000)->create(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);
        $facts = fn (): array => [
            $this->connection->fetchAssociative('SELECT d.amount_rappen, d.package, d.stage_code, v.package AS on_venue, v.package_granted FROM crm_deals d JOIN venues v ON v.id = d.venue_id WHERE d.id = ?', [$deal->id()]),
            $this->connection->fetchAllAssociative('SELECT * FROM crm_renewals WHERE deal_id = ?', [$deal->id()]),
            $this->rows('SELECT count(*) FROM crm_tasks WHERE deal_id = ?', $deal->id()),
        ];
        $before = $facts();

        $this->dispatch(new RollContract($deal->id()));

        self::assertSame($before, $facts());
    }

    public function test_after_a_done_reminder_the_next_term_gets_its_own(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01');
        $done = TaskFactory::new()->done(new \DateTimeImmutable('2027-12-05 09:00 UTC'))->create(['deal' => $deal, 'isRenewal' => true]);

        $this->dispatch(new RollContract($deal->id()));

        self::assertSame(
            ['is_renewal' => false, 'done' => true],
            $this->connection->fetchAssociative('SELECT is_renewal, done_at IS NOT NULL AS done FROM crm_tasks WHERE id = ?', [$done->id()]),
        );

        self::mockTime('2028-11-17 02:15:00 UTC');
        $this->em->clear();
        self::assertSame([$deal->id()], array_column($this->renewals()->all(), 'dealId'));
        self::assertSame([$deal->id()], $this->renewals()->withoutTask());
        $next = EntityId::generate();
        self::assertTrue($this->dispatch(new CreateRenewalTask($next, $deal->id())));
        self::assertSame('2028-12-02', $this->connection->fetchOne('SELECT due_on FROM crm_tasks WHERE id = ? AND is_renewal', [$next]));
    }

    public function test_an_open_reminder_stays_the_only_one_and_follows_the_new_end(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01');
        $open = TaskFactory::createOne(['deal' => $deal, 'isRenewal' => true]);

        $this->dispatch(new RollContract($deal->id()));

        self::assertSame(
            [['id' => $open->id(), 'due_on' => '2028-12-02', 'is_renewal' => true, 'done_at' => null]],
            $this->connection->fetchAllAssociative('SELECT id, due_on, is_renewal, done_at FROM crm_tasks WHERE deal_id = ?', [$deal->id()]),
        );
    }

    public function test_an_open_invoice_task_bills_the_term_the_contract_rolled_into(): void
    {
        $deal = $this->contract('2027-01-01', '2028-01-01', ['amountRappen' => 120000]);
        RenewalFactory::new()->noticed(150000)->create(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);
        $invoice = TaskFactory::createOne(['deal' => $deal, 'kind' => TaskKind::RenewalInvoice]);

        $this->dispatch(new RollContract($deal->id()));

        $query = self::getContainer()->get(InvoicePrefillQuery::class);
        self::assertInstanceOf(InvoicePrefillQuery::class, $query);
        $facts = $query->deal($deal->id());
        self::assertSame(150000, $facts?->dealAmountRappen);
        self::assertSame('2028-01-01', $facts->dealContractStartOn?->format('Y-m-d'));
        self::assertSame('2029-01-01', $facts->dealContractEndOn?->format('Y-m-d'));
        self::assertNull($this->em->find(Task::class, $invoice->id())?->doneAt());
    }

    /**
     * @return list<string>
     */
    private function toRoll(): array
    {
        $this->em->clear();

        return $this->renewals()->toRoll();
    }

    private function renewals(): RenewalsQuery
    {
        $query = self::getContainer()->get(RenewalsQuery::class);
        self::assertInstanceOf(RenewalsQuery::class, $query);

        return $query;
    }
}
