<?php

declare(strict_types=1);

namespace App\Tests\Integration\Billing;

use App\Billing\ReadModel\InvoiceFiguresQuery;
use App\Billing\ReadModel\InvoiceMonth;
use App\Billing\ReadModel\Outstanding;
use App\Billing\ValueObject\InvoiceStatus;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Today is 2026-12-15. The invoices are plain rows, because some cases cannot come about through the entity. A month is
 * written as [invoiced, paid, open, overdue].
 */
final class InvoiceFiguresQueryTest extends KernelTestCase
{
    private const string NOT_DUE = '2027-01-31';

    private Connection $connection;

    protected function setUp(): void
    {
        self::bootKernel();
        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $this->connection = $connection;
        $this->connection->beginTransaction();
        $this->connection->executeStatement('DELETE FROM billing_invoices');
    }

    protected function tearDown(): void
    {
        $this->connection->rollBack();
        parent::tearDown();
    }

    public function test_only_open_partly_paid_and_paid_invoices_count(): void
    {
        $this->invoice(InvoiceStatus::Draft, '2026-12-01', 1, open: 1, due: '2026-12-14');
        $this->invoice(InvoiceStatus::Transferring, '2026-12-01', 20, open: 20, due: '2026-12-14');
        $this->invoice(InvoiceStatus::Open, '2026-12-01', 300, open: 300, due: '2026-12-14');
        $this->invoice(InvoiceStatus::PartlyPaid, '2026-12-01', 4_000, paid: 1_000, open: 3_000, due: '2026-12-14', lastPaidOn: '2026-12-10');
        $this->invoice(InvoiceStatus::Paid, '2026-12-01', 50_000, paid: 50_000, due: '2026-12-14', lastPaidOn: '2026-12-10');
        $this->invoice(InvoiceStatus::Cancelled, '2026-12-01', 600_000, paid: 200_000, open: 400_000, due: '2026-12-14', lastPaidOn: '2026-12-10');

        self::assertSame(['2026-12' => [54_300, 51_000, 3_300, 3_300]], $this->monthsWithFigures());
        self::assertEquals(new Outstanding(3_300, 2, 3_300, 2), $this->outstanding());
    }

    public function test_the_window_starts_eleven_months_before_this_one_and_a_month_ends_with_its_last_day(): void
    {
        $this->invoice(InvoiceStatus::Open, '2025-12-31', 1, open: 1);
        $this->invoice(InvoiceStatus::Open, '2026-01-01', 20, open: 20);
        $this->invoice(InvoiceStatus::Open, '2026-11-30', 300, open: 300);
        $this->invoice(InvoiceStatus::Open, '2026-12-01', 4_000, open: 4_000);

        self::assertSame([
            '2026-01' => [20, 0, 20, 0],
            '2026-11' => [300, 0, 300, 0],
            '2026-12' => [4_000, 0, 4_000, 0],
        ], $this->monthsWithFigures());
    }

    public function test_an_invoice_is_overdue_from_the_day_after_its_due_day(): void
    {
        $this->invoice(InvoiceStatus::Open, '2026-11-15', 100, open: 100, due: '2026-12-15');
        $this->invoice(InvoiceStatus::Open, '2026-11-14', 20, open: 20, due: '2026-12-14');

        self::assertSame(['2026-11' => [120, 0, 120, 20]], $this->monthsWithFigures());
        self::assertEquals(new Outstanding(120, 2, 20, 1), $this->outstanding());
    }

    public function test_a_payment_counts_in_the_month_of_the_last_payment_or_else_of_the_invoice(): void
    {
        $this->invoice(InvoiceStatus::Paid, '2025-12-20', 7, paid: 7, lastPaidOn: '2026-01-05');
        $this->invoice(InvoiceStatus::Paid, '2026-09-10', 200, paid: 200);
        $this->invoice(InvoiceStatus::Paid, '2026-10-05', 1_000, paid: 1_000, lastPaidOn: '2026-11-30');
        $this->invoice(InvoiceStatus::PartlyPaid, '2026-10-10', 50_000, paid: 15_000, open: 35_000, lastPaidOn: '2026-12-01');

        self::assertSame([
            '2026-01' => [0, 7, 0, 0],
            '2026-09' => [200, 200, 0, 0],
            '2026-10' => [51_000, 0, 35_000, 0],
            '2026-11' => [0, 1_000, 0, 0],
            '2026-12' => [0, 15_000, 0, 0],
        ], $this->monthsWithFigures());
    }

    public function test_an_open_invoice_outside_the_twelve_months_is_only_outstanding(): void
    {
        $this->invoice(InvoiceStatus::Open, '2025-06-10', 500, open: 500, due: '2025-07-10');
        $this->invoice(InvoiceStatus::Open, '2027-01-01', 60, open: 60);

        self::assertSame([], $this->monthsWithFigures());
        self::assertEquals(new Outstanding(560, 2, 500, 1), $this->outstanding());
    }

    public function test_an_overpaid_invoice_lowers_no_open_figure(): void
    {
        $this->invoice(InvoiceStatus::Paid, '2026-12-01', 1_000, paid: 1_200, open: -200, due: '2026-12-14', lastPaidOn: '2026-12-10');
        $this->invoice(InvoiceStatus::Open, '2026-12-01', 500, open: 500, due: '2026-12-14');

        self::assertSame(['2026-12' => [1_500, 1_200, 500, 500]], $this->monthsWithFigures());
        self::assertEquals(new Outstanding(500, 1, 500, 1), $this->outstanding());
    }

    public function test_without_invoices_there_are_twelve_months_of_zeros(): void
    {
        $zurich = new \DateTimeZone('Europe/Zurich');

        self::assertEquals([
            new InvoiceMonth(new \DateTimeImmutable('2026-01-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-02-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-03-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-04-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-05-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-06-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-07-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-08-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-09-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-10-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-11-01', $zurich), 0, 0, 0, 0),
            new InvoiceMonth(new \DateTimeImmutable('2026-12-01', $zurich), 0, 0, 0, 0),
        ], $this->query()->months(self::today()));
        self::assertEquals(new Outstanding(0, 0, 0, 0), $this->outstanding());
    }

    private function invoice(
        InvoiceStatus $state,
        string $issuedOn,
        int $total,
        int $paid = 0,
        int $open = 0,
        string $due = self::NOT_DUE,
        ?string $lastPaidOn = null,
    ): void {
        $id = EntityId::generate();
        $this->connection->insert('billing_invoices', [
            'id' => $id,
            'company_id' => EntityId::generate(),
            'customer_name' => 'Schloss Beispiel AG',
            'customer_street' => 'Schlossweg 1',
            'customer_postcode' => '3000',
            'customer_city' => 'Bern',
            'title' => 'Paket Premium',
            'issued_on' => $issuedOn,
            'due_on' => $due,
            'state' => $state->value,
            'net_rappen' => $total,
            'vat_rappen' => 0,
            'total_rappen' => $total,
            'paid_rappen' => $paid,
            'open_rappen' => $open,
            'last_paid_on' => $lastPaidOn,
            'reference' => $state->isIssued() ? $id : null,
            'number' => $state->isIssued() ? 'RE-'.$id : null,
        ]);
    }

    /**
     * @return array<string, array{int, int, int, int}> without the months that are all zero
     */
    private function monthsWithFigures(): array
    {
        $months = [];
        foreach ($this->query()->months(self::today()) as $row) {
            $figures = [$row->invoicedRappen, $row->paidRappen, $row->openRappen, $row->overdueRappen];
            if ([0, 0, 0, 0] !== $figures) {
                $months[$row->month->format('Y-m')] = $figures;
            }
        }

        return $months;
    }

    private function outstanding(): Outstanding
    {
        return $this->query()->outstanding(self::today());
    }

    private function query(): InvoiceFiguresQuery
    {
        return new InvoiceFiguresQuery($this->connection);
    }

    private static function today(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-15', new \DateTimeZone('Europe/Zurich'));
    }
}
