<?php

declare(strict_types=1);

namespace App\Tests\Integration\Billing;

use App\Billing\Command\BeginTransfer;
use App\Billing\Command\CancelInvoice;
use App\Billing\Command\CompleteTransfer;
use App\Billing\Command\DeleteInvoice;
use App\Billing\Command\PrepareCustomer;
use App\Billing\Command\RefreshInvoices;
use App\Billing\Command\SaveInvoice;
use App\Billing\Command\SendInvoice;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Exception\InvalidInvoiceLines;
use App\Billing\Exception\InvoiceHasPayments;
use App\Billing\Exception\InvoiceNotFound;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Exception\StaleInvoice;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceState;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Billing\RunsInvoiceCommands;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Everything around the transfer (#113): write, change and delete a draft, then send, cancel and refresh what is issued.
 */
final class ManageInvoicesTest extends KernelTestCase
{
    use RunsInvoiceCommands;

    public function test_a_new_invoice_is_stored_with_its_lines_and_totals(): void
    {
        $id = $this->draft([new InvoiceLineInput('Premium 2027', 1, 49000), new InvoiceLineInput('Fotos', 2, 5000)]);

        $this->assertInvoice([
            'company_id' => self::COMPANY,
            'deal_id' => self::DEAL,
            'customer_name' => 'Schloss Beispiel AG',
            'customer_street' => 'Schlossweg 1',
            'customer_postcode' => '3000',
            'customer_city' => 'Bern',
            'customer_email' => 'rechnung@example.ch',
            'title' => 'Premium 2027',
            'issued_on' => '2027-01-04',
            'due_on' => '2027-02-03',
            'state' => 'draft',
            'net_rappen' => 59000,
            'vat_rappen' => 4779,
            'total_rappen' => 63780,
            'reference' => null,
        ], $id);
        self::assertSame([[1, 'Premium 2027', 1, 49000, 810], [2, 'Fotos', 2, 5000, 810]], $this->lines($id));
        self::assertSame(0, $this->billing->totalCalls());
    }

    public function test_a_change_rewrites_everything_but_location_and_deal(): void
    {
        $id = $this->draft([new InvoiceLineInput('Premium 2027', 1, 49000), new InvoiceLineInput('Fotos', 2, 5000)]);
        $loadedAt = $this->updatedAt($id);
        self::mockTime('2027-01-04 09:05:00 UTC');

        $this->dispatch(new SaveInvoice(
            $id,
            EntityId::generate(),
            null,
            new CustomerDetails('Schloss Neu AG', 'Neuweg 2', '3600', 'Thun', null),
            'Premium Plus',
            new \DateTimeImmutable('2027-01-05'),
            new \DateTimeImmutable('2027-02-04'),
            [new InvoiceLineInput('Premium Plus', 1, 49000)],
            $loadedAt,
        ));

        $this->assertInvoice([
            'company_id' => self::COMPANY,
            'deal_id' => self::DEAL,
            'customer_name' => 'Schloss Neu AG',
            'customer_street' => 'Neuweg 2',
            'customer_postcode' => '3600',
            'customer_city' => 'Thun',
            'customer_email' => null,
            'title' => 'Premium Plus',
            'issued_on' => '2027-01-05',
            'due_on' => '2027-02-04',
            'net_rappen' => 49000,
            'vat_rappen' => 3969,
            'total_rappen' => self::TOTAL_RAPPEN,
            "created_at AT TIME ZONE 'UTC'" => '2027-01-04 09:00:00',
            "updated_at AT TIME ZONE 'UTC'" => '2027-01-04 09:05:00',
        ], $id);
        self::assertSame([[1, 'Premium Plus', 1, 49000, 810]], $this->lines($id));
    }

    public function test_the_second_of_two_people_is_refused(): void
    {
        $id = $this->draft();
        $loadedAt = $this->updatedAt($id);
        self::mockTime('2027-01-04 09:05:00 UTC');
        $this->dispatch(self::saveCommand($id, [new InvoiceLineInput('Die erste', 1, 100)], $loadedAt));

        $this->assertFails(StaleInvoice::class, self::saveCommand($id, [new InvoiceLineInput('Die zweite', 1, 200)], $loadedAt));

        $this->assertInvoice(['net_rappen' => 100], $id);
        self::assertSame([[1, 'Die erste', 1, 100, 810]], $this->lines($id));
        self::assertSame([['action' => 'created'], ['action' => 'changed']], $this->audit($id));
    }

    #[DataProvider('refusedLineCounts')]
    public function test_a_wrong_number_of_lines_stores_nothing(int $count): void
    {
        $id = EntityId::generate();

        $this->assertFails(InvalidInvoiceLines::class, self::saveCommand($id, self::manyLines($count)));

        self::assertSame(0, $this->connection->fetchOne('SELECT COUNT(*) FROM billing_invoices WHERE id = ?', [$id]));
        self::assertSame([], $this->lines($id));
        self::assertSame([], $this->audit($id));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function refusedLineCounts(): iterable
    {
        yield 'none' => [0];
        yield '21' => [21];
    }

    public function test_twenty_lines_are_stored(): void
    {
        self::assertSame(range(1, 20), array_column($this->lines($this->draft(self::manyLines(20))), 0));
    }

    public function test_a_deleted_draft_takes_its_lines_along_and_leaves_the_customer(): void
    {
        $id = $this->draft();
        $this->dispatch(new PrepareCustomer($id, null, true, null));

        $this->dispatch(new DeleteInvoice($id));

        self::assertSame(0, $this->connection->fetchOne('SELECT COUNT(*) FROM billing_invoices WHERE id = ?', [$id]));
        self::assertSame([], $this->lines($id));
        self::assertSame('1', $this->linkedCustomer());
        self::assertSame([['action' => 'created'], ['action' => 'customer_linked'], ['action' => 'deleted']], $this->audit($id));

        $this->em->clear();
        $this->assertFails(InvoiceNotFound::class, new DeleteInvoice($id));
    }

    public function test_each_state_refuses_the_commands_of_the_others(): void
    {
        $id = $this->draft();
        $this->assertNotInState($id, 'draft', new CompleteTransfer($id), self::send($id), new CancelInvoice($id), new RefreshInvoices($id));

        $this->transfer($id);
        $this->assertNotInState(
            $id,
            'open',
            self::saveCommand($id, loadedAt: $this->updatedAt($id)),
            new DeleteInvoice($id),
            new PrepareCustomer($id, null, true, '1'),
            new BeginTransfer($id),
            new CompleteTransfer($id),
        );

        $this->dispatch(new CancelInvoice($id));
        $this->assertNotInState($id, 'cancelled', self::send($id), new CancelInvoice($id), new DeleteInvoice($id));
    }

    public function test_a_sent_invoice_keeps_the_address_and_the_time(): void
    {
        $id = $this->issued();
        $this->billing->failNext('send', BillingUnavailable::because('timeout'));
        $this->assertFails(BillingUnavailable::class, self::send($id));
        $this->assertInvoice(['sent_to' => null, 'sent_at' => null], $id);

        self::mockTime('2027-01-05 10:00:00 UTC');
        $this->dispatch(self::send($id));

        $this->assertInvoice(['state' => 'open', 'sent_to' => 'buchhaltung@example.ch', "sent_at AT TIME ZONE 'UTC'" => '2027-01-05 10:00:00'], $id);
        self::assertSame(2, $this->billing->calls('send'));
    }

    #[DataProvider('cancelledWhere')]
    public function test_a_cancelled_invoice_keeps_its_amounts(bool $cancelledElsewhere): void
    {
        $id = $this->issued();
        if ($cancelledElsewhere) {
            $this->elsewhere->cancel('1');
        }

        $this->dispatch(new CancelInvoice($id));

        $this->assertInvoice(['state' => 'cancelled', 'number' => 'RE-00001', 'total_rappen' => self::TOTAL_RAPPEN], $id);
        self::assertSame(InvoiceState::Cancelled, $this->elsewhere->invoice('1')->state);
        self::assertSame($cancelledElsewhere ? 0 : 1, $this->billing->calls('cancel'));
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function cancelledWhere(): iterable
    {
        yield 'here' => [false];
        yield 'over there before' => [true];
    }

    public function test_an_invoice_with_a_payment_is_not_cancelled(): void
    {
        $id = $this->issued();
        $this->elsewhere->recordPayment('1', 1000, new \DateTimeImmutable('2027-01-20'));

        $this->assertFails(InvoiceHasPayments::class, new CancelInvoice($id));

        $this->assertInvoice(['state' => 'open', 'paid_rappen' => 0], $id);
        self::assertSame(InvoiceState::PartlyPaid, $this->elsewhere->invoice('1')->state);
        self::assertSame(0, $this->billing->calls('cancel'));
    }

    public function test_a_refresh_of_one_follows_the_payments(): void
    {
        $id = $this->issued();
        $this->elsewhere->recordPayment('1', self::TOTAL_RAPPEN, new \DateTimeImmutable('2027-01-20'));
        $paid = ['state' => 'paid', 'paid_rappen' => self::TOTAL_RAPPEN, 'open_rappen' => 0, 'last_paid_on' => '2027-01-20'];

        self::assertSame([], $this->dispatch(new RefreshInvoices($id)));
        $this->assertInvoice($paid, $id);

        // The day is asked for only when the amount has changed.
        $this->dispatch(new RefreshInvoices($id));
        $this->assertInvoice($paid, $id);
        self::assertSame(1, $this->billing->calls('lastPaymentOn'));

        // Somebody removes the payment over there.
        $this->elsewhere->issue('1');
        $this->dispatch(new RefreshInvoices($id));
        $this->assertInvoice(['state' => 'open', 'paid_rappen' => 0, 'open_rappen' => self::TOTAL_RAPPEN, 'last_paid_on' => null], $id);
        self::assertSame(1, $this->billing->calls('lastPaymentOn'));
        self::assertNotContains(['action' => 'refreshed'], $this->audit($id));
    }

    public function test_a_refresh_of_one_that_is_gone_over_there_is_refused(): void
    {
        $id = $this->issued();
        $this->loseElsewhere($id);

        $this->assertFails(BillingRequestRefused::class, new RefreshInvoices($id));

        $this->assertInvoice(['state' => 'open'], $id);
    }

    public function test_a_refresh_of_all_stores_the_found_and_returns_the_number_of_the_lost(): void
    {
        $draft = $this->draft();
        $lost = $this->issued();
        $this->loseElsewhere($lost);
        $partly = $this->issued();
        $this->elsewhere->recordPayment('2', 1000, new \DateTimeImmutable('2027-01-20'));
        $this->dispatch(new RefreshInvoices($partly));
        $this->assertInvoice(['state' => 'partly_paid', 'last_paid_on' => '2027-01-20'], $partly);
        $this->elsewhere->recordPayment('2', self::TOTAL_RAPPEN - 1000, new \DateTimeImmutable('2027-01-29'));

        self::assertSame(['RE-00099'], $this->dispatch(new RefreshInvoices()));

        $this->assertInvoice(['state' => 'draft'], $draft);
        $this->assertInvoice(['state' => 'open'], $lost);
        $this->assertInvoice(['state' => 'paid', 'open_rappen' => 0, 'last_paid_on' => '2027-01-29'], $partly);
        self::assertSame(1, $this->billing->calls('invoices'));
    }

    public function test_a_refresh_of_all_without_an_open_invoice_asks_nobody(): void
    {
        $this->draft();
        $this->dispatch(new CancelInvoice($this->issued()));
        $before = $this->billing->totalCalls();

        self::assertSame([], $this->dispatch(new RefreshInvoices()));
        self::assertSame($before, $this->billing->totalCalls());
    }

    public function test_the_audit_rows_hold_the_action_and_nothing_else(): void
    {
        $id = $this->draft();
        $this->dispatch(self::saveCommand($id, loadedAt: $this->updatedAt($id)));
        $this->transfer($id);
        $this->dispatch(self::send($id));
        $this->dispatch(new RefreshInvoices($id));
        $this->dispatch(new CancelInvoice($id));

        self::assertSame([
            ['action' => 'created'],
            ['action' => 'changed'],
            ['action' => 'customer_linked'],
            ['action' => 'transfer'],
            ['action' => 'sent'],
            ['action' => 'cancelled'],
        ], $this->audit($id));
    }

    private function assertNotInState(string $id, string $state, object ...$commands): void
    {
        $before = $this->billing->totalCalls();
        foreach ($commands as $command) {
            $this->assertFails(InvoiceNotInState::class, $command);
        }

        $this->assertInvoice(['state' => $state], $id);
        self::assertSame($before, $this->billing->totalCalls());
    }

    private function issued(): string
    {
        $id = $this->draft();
        self::assertNull($this->transfer($id));

        return $id;
    }

    /**
     * Our row names an invoice that the other system does not have.
     */
    private function loseElsewhere(string $id): void
    {
        $this->connection->executeStatement("UPDATE billing_invoices SET reference = '99', number = 'RE-00099' WHERE id = ?", [$id]);
    }

    private static function send(string $id): SendInvoice
    {
        return new SendInvoice($id, 'buchhaltung@example.ch', 'Rechnung', 'Guten Tag');
    }

    /**
     * @return list<InvoiceLineInput>
     */
    private static function manyLines(int $count): array
    {
        return array_fill(0, $count, new InvoiceLineInput('Premium 2027', 1, 100));
    }

    /**
     * What the edit page sends back as `loadedAt`.
     */
    private function updatedAt(string $id): string
    {
        return (string) $this->connection->fetchOne('SELECT EXTRACT(EPOCH FROM updated_at)::bigint FROM billing_invoices WHERE id = ?', [$id]);
    }

    /**
     * @return list<list<mixed>> position, text, quantity, unit price, VAT
     */
    private function lines(string $id): array
    {
        return $this->connection->fetchAllNumeric('SELECT position, text, quantity, unit_price_rappen, vat_basis_points FROM billing_invoice_lines WHERE invoice_id = ? ORDER BY position', [$id]);
    }
}
