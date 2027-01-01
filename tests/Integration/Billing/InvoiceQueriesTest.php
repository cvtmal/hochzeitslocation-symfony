<?php

declare(strict_types=1);

namespace App\Tests\Integration\Billing;

use App\Billing\ReadModel\InvoiceListQuery;
use App\Billing\ReadModel\InvoiceListRow;
use App\Billing\ReadModel\InvoiceRecordQuery;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceStatus;
use App\Billing\ValueObject\InvoiceTab;
use App\Billing\ValueObject\InvoiceTotals;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Billing\RunsInvoiceCommands;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

/**
 * `overdue` compares with the database's clock, which no test can set: the dates here are counted from its day.
 */
final class InvoiceQueriesTest extends KernelTestCase
{
    use RunsInvoiceCommands;

    public function test_each_tab_has_its_states_and_its_count(): void
    {
        foreach (InvoiceStatus::cases() as $status) {
            $this->insert($status);
        }

        $counts = $this->list()->counts();
        $expected = [
            'all' => 6,
            'draft' => 2,
            'open' => 2,
            'paid' => 1,
            'cancelled' => 1,
        ];
        foreach (InvoiceTab::cases() as $tab) {
            $page = $this->list()->page($tab, 1, $counts);

            self::assertSame($expected[$tab->value], $counts->of($tab));
            self::assertSame($expected[$tab->value], $page->total);
            self::assertEqualsCanonicalizing($tab->statuses(), array_map(static fn (InvoiceListRow $row): InvoiceStatus => $row->status, $page->rows));
        }
    }

    public function test_an_empty_list_has_one_page(): void
    {
        $page = $this->list()->page(InvoiceTab::All, 7, $this->list()->counts());

        self::assertSame([[], 0, 1, 1], [$page->rows, $page->total, $page->page, $page->lastPage]);
    }

    public function test_the_newest_comes_first_and_the_id_decides_within_a_day(): void
    {
        $old = $this->insert(InvoiceStatus::Draft, issuedIn: -3);
        $first = $this->insert(InvoiceStatus::Draft, issuedIn: 0);
        $second = $this->insert(InvoiceStatus::Draft, issuedIn: 0);
        $older = $this->insert(InvoiceStatus::Draft, issuedIn: -5);

        self::assertSame([$second, $first, $old, $older], self::ids($this->list()->page(InvoiceTab::All, 1, $this->list()->counts())->rows));
    }

    public function test_a_page_has_fifty_rows_and_a_page_too_far_is_the_last(): void
    {
        $oldest = $this->insert(InvoiceStatus::Draft, issuedIn: -9);
        for ($i = 0; $i < InvoiceListQuery::PER_PAGE; ++$i) {
            $this->insert(InvoiceStatus::Draft);
        }
        $counts = $this->list()->counts();

        $first = $this->list()->page(InvoiceTab::Drafts, 1, $counts);
        self::assertCount(50, $first->rows);
        self::assertSame([51, 2], [$first->total, $first->lastPage]);

        $last = $this->list()->page(InvoiceTab::Drafts, \PHP_INT_MAX, $counts);
        self::assertSame(2, $last->page);
        self::assertSame([$oldest], self::ids($last->rows));
    }

    public function test_only_what_is_owed_after_its_due_day_is_overdue(): void
    {
        $late = [];
        foreach (InvoiceStatus::cases() as $status) {
            $late[$this->insert($status, issuedIn: -30, dueIn: -1)] = \in_array($status, [InvoiceStatus::Open, InvoiceStatus::PartlyPaid], true);
        }
        $today = $this->insert(InvoiceStatus::Open, issuedIn: -30, dueIn: 0);

        $overdue = array_column($this->list()->page(InvoiceTab::All, 1, $this->list()->counts())->rows, 'overdue', 'id');
        foreach ($late + [$today => false] as $id => $expected) {
            self::assertSame($expected, $overdue[$id]);
            self::assertSame($expected, $this->record()->find($id)?->overdue);
        }
    }

    public function test_an_amount_is_open_only_where_it_can_be_owed(): void
    {
        foreach (InvoiceStatus::cases() as $status) {
            $id = $this->insert($status, openRappen: 300);
            $expected = \in_array($status, [InvoiceStatus::Open, InvoiceStatus::PartlyPaid, InvoiceStatus::Paid], true) ? 300 : null;

            self::assertSame($expected, $this->record()->find($id)?->openRappen);
        }
    }

    public function test_a_deal_has_all_its_invoices_newest_first(): void
    {
        $old = $this->insert(InvoiceStatus::Cancelled, issuedIn: -3, dealId: self::DEAL);
        $new = $this->insert(InvoiceStatus::Draft, dealId: self::DEAL);
        $this->insert(InvoiceStatus::Open, dealId: EntityId::generate());
        $this->insert(InvoiceStatus::Open);

        $rows = $this->list()->ofDeal(self::DEAL);

        self::assertSame([$new, $old], self::ids($rows));
        self::assertNull($rows[0]->number);
        self::assertSame('RE-'.$old, $rows[1]->number);
        self::assertSame([], $this->list()->ofDeal('not-a-uuid'));
    }

    public function test_the_record_of_a_draft(): void
    {
        $lines = [new InvoiceLineInput("Premium 2027\nzweite Zeile", 2, 49000), new InvoiceLineInput('Fotos', 1, 12050, 0)];
        $id = $this->draft($lines);

        $record = $this->record()->find($id);

        self::assertNotNull($record);
        self::assertEquals($lines, $record->lines);
        self::assertEquals(new CustomerDetails('Schloss Beispiel AG', 'Schlossweg 1', '3000', 'Bern', 'rechnung@example.ch'), $record->customer);
        self::assertEquals(InvoiceTotals::of($lines), $record->totals);
        self::assertSame([self::COMPANY, self::DEAL, 'Premium 2027'], [$record->companyId, $record->dealId, $record->title]);
        self::assertSame(['2027-01-04', '2027-02-03'], [$record->issuedOn->format('Y-m-d'), $record->dueOn->format('Y-m-d')]);
        self::assertSame(InvoiceStatus::Draft, $record->status);
        self::assertSame((string) new \DateTimeImmutable('2027-01-04 09:00:00 UTC')->getTimestamp(), $record->loadedAt);
        self::assertSame([null, null, null, null, null, null, null], [$record->number, $record->reference, $record->customerReference, $record->lastPaidOn, $record->sentAt, $record->sentTo, $record->refreshedAt]);

        // The token is the one that the save compares.
        $this->dispatch(self::saveCommand($id, loadedAt: $record->loadedAt));
        self::assertCount(1, $this->record()->find($id)->lines ?? []);
    }

    public function test_the_record_of_an_issued_invoice(): void
    {
        $id = $this->draft();
        self::assertNull($this->transfer($id));

        $record = $this->record()->find($id);

        self::assertNotNull($record);
        self::assertSame(InvoiceStatus::Open, $record->status);
        self::assertNotNull($record->number);
        self::assertNotNull($record->reference);
        self::assertNotNull($this->linkedCustomer());
        self::assertSame($this->linkedCustomer(), $record->customerReference);
        self::assertSame([0, self::TOTAL_RAPPEN], [$record->paidRappen, $record->openRappen]);
        self::assertSame('2027-01-04 09:00', $record->refreshedAt?->format('Y-m-d H:i'));
    }

    public function test_an_unknown_and_a_malformed_id_have_no_record(): void
    {
        self::assertNull($this->record()->find(EntityId::generate()));
        self::assertNull($this->record()->find('not-a-uuid'));
    }

    public function test_the_partials_of_state_and_amount(): void
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        foreach (InvoiceStatus::cases() as $status) {
            self::assertSame(1, substr_count($twig->render('admin/billing/invoice/_status.html.twig', ['status' => $status]), 'class="pill '));
        }
        $overdue = $twig->render('admin/billing/invoice/_status.html.twig', ['status' => InvoiceStatus::Open, 'overdue' => true]);
        self::assertStringContainsString('pill--blue', $overdue);
        self::assertMatchesRegularExpression('/pill--red">\s*Überfällig/', $overdue);

        self::assertSame('CHF 1&#039;250.50', $twig->render('admin/billing/invoice/_amount.html.twig', ['rappen' => 125050]));
        self::assertSame('−CHF 0.02', $twig->render('admin/billing/invoice/_amount.html.twig', ['rappen' => -2]));
    }

    private function insert(InvoiceStatus $status, int $issuedIn = -1, int $dueIn = 30, ?string $dealId = null, int $openRappen = 0): string
    {
        $id = EntityId::generate();
        $this->connection->executeStatement(
            <<<'SQL'
                INSERT INTO billing_invoices (id, company_id, deal_id, customer_name, customer_street, customer_postcode, customer_city, title,
                                              issued_on, due_on, state, net_rappen, vat_rappen, total_rappen, open_rappen, reference, number)
                SELECT :id, :company, :deal, 'Schloss Beispiel AG', 'Schlossweg 1', '3000', 'Bern', 'Premium',
                       today + :issued::int, today + :due::int, :state, 49000, 3969, 52970, :open, :reference, :number
                FROM (SELECT (now() AT TIME ZONE 'Europe/Zurich')::date AS today) AS clock
                SQL,
            [
                'id' => $id,
                'company' => self::COMPANY,
                'deal' => $dealId,
                'issued' => $issuedIn,
                'due' => $dueIn,
                'state' => $status->value,
                'open' => $openRappen,
                'reference' => $status->isIssued() ? $id : null,
                'number' => $status->isIssued() ? 'RE-'.$id : null,
            ],
        );

        return $id;
    }

    /**
     * @param list<InvoiceListRow> $rows
     *
     * @return list<string>
     */
    private static function ids(array $rows): array
    {
        return array_map(static fn (InvoiceListRow $row): string => $row->id, $rows);
    }

    private function list(): InvoiceListQuery
    {
        return new InvoiceListQuery($this->connection);
    }

    private function record(): InvoiceRecordQuery
    {
        return new InvoiceRecordQuery($this->connection);
    }
}
