<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\Command\ChangeContractTerm;
use App\Crm\Entity\Deal;
use App\Crm\Exception\ContractEndsBeforeStart;
use App\Crm\Exception\StaleProperty;
use App\Crm\ValueObject\CompanyStage;
use App\Crm\ValueObject\TaskKind;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\RenewalFactory;
use App\Factory\TaskFactory;
use App\Tests\Support\Admin\RollsBackDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Zenstruck\Foundry\Test\Factories;

/**
 * «Laufzeit ändern» (S39): both dates at once, each can be emptied, stale when one of the two moved. How the renewal
 * task and the company's stage follow is in CreateRenewalTaskTest and CompanyStageSyncTest. A cancelled term stays
 * cancelled (#129).
 */
final class ChangeContractTermTest extends KernelTestCase
{
    use DispatchesCrmCommands;
    use Factories;
    use RollsBackDatabase;

    private const array TERM = ['2027-01-01', '2027-12-31'];

    /**
     * @return iterable<string, array{array{?string, ?string}}>
     */
    public static function terms(): iterable
    {
        yield 'both dates' => [['2027-02-01', '2028-03-01']];
        yield 'one day' => [['2027-02-01', '2027-02-01']];
        yield 'no start' => [[null, '2027-12-31']];
        yield 'no end' => [['2027-01-01', null]];
        yield 'no term' => [[null, null]];
    }

    /**
     * @param array{?string, ?string} $term
     */
    #[DataProvider('terms')]
    public function test_the_term_is_written(array $term): void
    {
        $deal = self::deal('won', self::TERM);

        $this->dispatch(self::change($deal, $term, self::TERM));

        self::assertSame($term, $this->termOf($deal));
        self::assertEquals(
            [['command' => ChangeContractTerm::class, 'changes' => ['start_on' => $term[0], 'end_on' => $term[1]]]],
            $this->auditRows('deal', $deal->id()),
        );
    }

    public function test_the_stored_term_again_changes_nothing(): void
    {
        $deal = self::deal('won', self::TERM);
        $this->connection->executeStatement("UPDATE crm_deals SET updated_at = '2026-01-01' WHERE id = ?", [$deal->id()]);
        $this->em->clear();

        // Somebody else saved the same dates first: no conflict.
        $this->dispatch(self::change($deal, self::TERM, [null, null]));

        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_deals WHERE id = ? AND updated_at = '2026-01-01'", $deal->id()));
    }

    /**
     * @return iterable<string, array{array{?string, ?string}}>
     */
    public static function stalePairs(): iterable
    {
        yield 'another start' => [['2026-01-01', '2027-12-31']];
        yield 'another end' => [['2027-01-01', '2028-12-31']];
        yield 'no end yet' => [['2027-01-01', null]];
    }

    /**
     * @param array{?string, ?string} $expected
     */
    #[DataProvider('stalePairs')]
    public function test_one_date_that_moved_meanwhile_is_stale(array $expected): void
    {
        $deal = self::deal('won', self::TERM);

        self::assertSame('contract_term', $this->failure(self::change($deal, ['2027-02-01', '2028-03-01'], $expected), StaleProperty::class)->field);

        self::assertSame(self::TERM, $this->termOf($deal));
    }

    public function test_an_end_before_the_start_is_refused(): void
    {
        $deal = self::deal('won', self::TERM);

        self::assertSame($deal->id(), $this->failure(self::change($deal, ['2027-02-01', '2027-01-31'], self::TERM), ContractEndsBeforeStart::class)->dealId);

        self::assertSame(self::TERM, $this->termOf($deal));
    }

    /**
     * A deal that left «Gewonnen» keeps its dates, and they can be corrected; nothing else hangs on them.
     */
    public function test_an_open_deal_keeps_its_stage_its_task_and_the_companys_stage(): void
    {
        $company = CompanyFactory::new()->inStage(CompanyStage::Customer)->create();
        $deal = self::deal('offer', self::TERM, ['company' => $company]);
        $task = TaskFactory::createOne(['deal' => $deal, 'isRenewal' => true, 'dueOn' => new \DateTimeImmutable('2027-12-01')]);

        $this->dispatch(self::change($deal, ['2019-01-01', '2020-01-01'], self::TERM));

        self::assertSame(['2019-01-01', '2020-01-01'], $this->termOf($deal));
        self::assertSame('offer', $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertSame('customer', $this->connection->fetchOne('SELECT stage FROM crm_companies WHERE id = ?', [$company->id()]));
        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_tasks WHERE id = ? AND due_on = '2027-12-01' AND done_at IS NULL", $task->id()));
    }

    public function test_a_corrected_end_keeps_the_cancellation_and_moves_the_downgrade(): void
    {
        $deal = self::deal('won', self::TERM);
        $record = RenewalFactory::new()->cancelled(new \DateTimeImmutable('2027-11-20 09:00:00 UTC'))->create(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);
        $task = TaskFactory::createOne(['deal' => $deal, 'kind' => TaskKind::Downgrade, 'dueOn' => $deal->contractEndOn()]);

        $this->dispatch(self::change($deal, ['2027-01-01', '2028-01-31'], self::TERM));

        $by = $record->cancelledBy()?->id();
        self::assertSame([['2027-12-31', '2027-11-20 09:00', $by, false], ['2028-01-31', '2027-11-20 09:00', $by, false]], $this->records($deal));
        self::assertSame(1, $this->rows("SELECT count(*) FROM crm_tasks WHERE id = ? AND due_on = '2028-01-31' AND done_at IS NULL", $task->id()));
    }

    public function test_the_notice_of_the_corrected_end_stays(): void
    {
        $deal = self::deal('won', self::TERM);
        $record = RenewalFactory::new()->cancelled(new \DateTimeImmutable('2027-11-20 09:00:00 UTC'))->create(['deal' => $deal, 'contractEndOn' => $deal->contractEndOn()]);
        RenewalFactory::new()->noticed()->create(['deal' => $deal, 'contractEndOn' => new \DateTimeImmutable('2028-01-31')]);

        $this->dispatch(self::change($deal, ['2027-01-01', '2028-01-31'], self::TERM));

        self::assertSame(['2028-01-31', '2027-11-20 09:00', $record->cancelledBy()?->id(), true], $this->records($deal)[1]);
    }

    public function test_an_emptied_end_and_a_term_nobody_cancelled_carry_nothing(): void
    {
        $emptied = self::deal('won', self::TERM);
        RenewalFactory::new()->cancelled()->create(['deal' => $emptied, 'contractEndOn' => $emptied->contractEndOn()]);
        $running = self::deal('won', self::TERM);
        RenewalFactory::new()->noticed()->create(['deal' => $running, 'contractEndOn' => $running->contractEndOn()]);

        $this->dispatch(self::change($emptied, ['2027-01-01', null], self::TERM));
        $this->dispatch(self::change($running, ['2027-01-01', '2028-01-31'], self::TERM));

        self::assertSame(['2027-12-31'], array_column($this->records($emptied), 0));
        self::assertSame([['2027-12-31', null, null, true]], $this->records($running));
    }

    /**
     * @return list<list<mixed>> end, cancelled at, by whom, whether a notice went
     */
    private function records(Deal $deal): array
    {
        return $this->connection->fetchAllNumeric(
            "SELECT contract_end_on, to_char(cancelled_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI'), cancelled_by_id, notice_sent_at IS NOT NULL FROM crm_renewals WHERE deal_id = ? ORDER BY contract_end_on",
            [$deal->id()],
        );
    }

    /**
     * @param array{?string, ?string} $term
     * @param array<string, mixed>    $attributes
     */
    private static function deal(string $stage, array $term, array $attributes = []): Deal
    {
        return DealFactory::new()->inStage($stage)->create(['contractStartOn' => self::day($term[0]), 'contractEndOn' => self::day($term[1])] + $attributes);
    }

    /**
     * @param array{?string, ?string} $term
     * @param array{?string, ?string} $expected
     */
    private static function change(Deal $deal, array $term, array $expected): ChangeContractTerm
    {
        return new ChangeContractTerm($deal->id(), self::day($term[0]), self::day($term[1]), self::day($expected[0]), self::day($expected[1]));
    }

    private static function day(?string $on): ?\DateTimeImmutable
    {
        return null === $on ? null : new \DateTimeImmutable($on);
    }

    /**
     * @return list<?string>
     */
    private function termOf(Deal $deal): array
    {
        $row = $this->connection->fetchNumeric('SELECT contract_start_on, contract_end_on FROM crm_deals WHERE id = ?', [$deal->id()]);
        self::assertIsArray($row);

        return $row;
    }
}
