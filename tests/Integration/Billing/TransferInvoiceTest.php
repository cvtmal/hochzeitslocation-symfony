<?php

declare(strict_types=1);

namespace App\Tests\Integration\Billing;

use App\Billing\Command\BeginTransfer;
use App\Billing\Command\CompleteTransfer;
use App\Billing\Command\DeleteInvoice;
use App\Billing\Command\PrepareCustomer;
use App\Billing\Exception\BillingNotConfigured;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\Exception\CustomerNotChosen;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\Exception\InvoiceTotalDiffers;
use App\Billing\ValueObject\Customer;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceState;
use App\Shared\Exception\DomainException;
use App\Tests\Support\Billing\RunsInvoiceCommands;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * The transfer of an invoice in its three commands (#113): a refusal gives the draft back and leaves nothing over
 * there, an unknown outcome stays `transferring`, and a repeat never issues a second invoice.
 */
final class TransferInvoiceTest extends KernelTestCase
{
    use RunsInvoiceCommands;

    public function test_the_first_transfer_creates_the_customer_and_issues_the_invoice(): void
    {
        $id = $this->draft();

        self::assertNull($this->transfer($id));

        $this->assertInvoice([
            'state' => 'open',
            'reference' => '1',
            'number' => 'RE-00001',
            'total_rappen' => self::TOTAL_RAPPEN,
            'paid_rappen' => 0,
            'open_rappen' => self::TOTAL_RAPPEN,
            'last_paid_on' => null,
            "refreshed_at AT TIME ZONE 'UTC'" => '2027-01-04 09:00:00',
        ], $id);
        self::assertSame('1', $this->linkedCustomer());
        self::assertEquals([self::customerAsInvoiced('1')], $this->elsewhere->searchCustomers(''));
        self::assertSame(InvoiceState::Open, $this->elsewhere->invoice('1')->state);
        self::assertSame(0, $this->billing->calls('lastPaymentOn'));
    }

    public function test_a_chosen_customer_is_linked_and_stays_as_it_is(): void
    {
        $chosen = $this->customerElsewhere();
        $before = $this->elsewhere->searchCustomers('');
        $id = $this->draft();

        self::assertNull($this->transfer($id, chosen: $chosen, createNew: false));

        $this->assertInvoice(['state' => 'open'], $id);
        self::assertSame($chosen, $this->linkedCustomer());
        self::assertEquals($before, $this->elsewhere->searchCustomers(''));
        self::assertSame('Schlossweg 1', $this->elsewhere->recipient('1')->street);
        self::assertSame(0, $this->billing->calls('createCustomer'));
    }

    public function test_the_linked_customer_is_used_until_another_one_is_chosen(): void
    {
        $this->transfer($this->draft());
        $another = $this->customerElsewhere();

        $second = $this->draft();
        self::assertNull($this->transfer($second, createNew: false, linked: '1'));
        $this->assertInvoice(['state' => 'open', 'reference' => '2'], $second);
        self::assertSame('1', $this->linkedCustomer());

        $third = $this->draft();
        self::assertNull($this->transfer($third, chosen: $another, createNew: false, linked: '1'));
        $this->assertInvoice(['state' => 'open', 'reference' => '3'], $third);
        self::assertSame($another, $this->linkedCustomer());
        self::assertSame(1, $this->billing->calls('createCustomer'));
    }

    public function test_a_double_click_creates_one_customer(): void
    {
        $id = $this->draft();
        $this->dispatch(new PrepareCustomer($id, null, true, null));
        $this->dispatch(new PrepareCustomer($id, null, true, null));

        self::assertSame('1', $this->linkedCustomer());
        self::assertSame(1, $this->billing->calls('createCustomer'));
    }

    public function test_without_a_linked_or_chosen_customer_nothing_is_asked(): void
    {
        $id = $this->draft();

        $this->assertFails(CustomerNotChosen::class, new PrepareCustomer($id, null, false, null));

        $this->assertInvoice(['state' => 'draft'], $id);
        self::assertSame(0, $this->billing->totalCalls());
    }

    public function test_while_transferring_the_linked_customer_stays(): void
    {
        $another = $this->customerElsewhere();
        $id = $this->draft();
        $this->dispatch(new PrepareCustomer($id, null, true, null));
        $this->dispatch(new BeginTransfer($id));
        $linked = $this->linkedCustomer();
        self::assertNotSame($another, $linked);

        $this->dispatch(new PrepareCustomer($id, $another, false, $linked));
        $this->dispatch(new PrepareCustomer($id, null, true, $linked));

        self::assertSame($linked, $this->linkedCustomer());
        self::assertSame(1, $this->billing->calls('createCustomer'));
    }

    #[DataProvider('customerFailures')]
    public function test_a_failure_at_the_customer_leaves_the_draft_and_no_link(DomainException $failure, bool $afterwards): void
    {
        $id = $this->draft();
        $this->billing->failNext('createCustomer', $failure, $afterwards);

        $this->assertFails($failure::class, new PrepareCustomer($id, null, true, null));

        $this->assertInvoice(['state' => 'draft'], $id);
        self::assertNull($this->linkedCustomer());
        self::assertSame([['action' => 'created']], $this->audit($id));
    }

    /**
     * @return iterable<string, array{DomainException, bool}>
     */
    public static function customerFailures(): iterable
    {
        yield 'not configured' => [BillingNotConfigured::tokenRefused(), false];
        yield 'unavailable after the write' => [BillingUnavailable::because('timeout'), true];
    }

    #[DataProvider('refusals')]
    public function test_a_refusal_gives_the_draft_back_and_leaves_none_over_there(string $method, DomainException $refusal): void
    {
        $id = $this->draft();
        $this->billing->failNext($method, $refusal);

        self::assertSame($refusal, $this->transfer($id));

        $this->assertInvoice(['state' => 'draft', 'reference' => null, 'number' => null], $id);
        self::assertSame([], $this->invoicesElsewhere());

        self::assertNull($this->transfer($id, createNew: false, linked: '1'));
        $this->assertInvoice(['state' => 'open'], $id);
        self::assertCount(1, $this->invoicesElsewhere());
    }

    /**
     * @return iterable<string, array{string, DomainException}>
     */
    public static function refusals(): iterable
    {
        foreach (['createDraft', 'issue'] as $method) {
            yield $method.' refused' => [$method, BillingRequestRefused::because('no')];
            yield $method.' not configured' => [$method, BillingNotConfigured::rightMissing()];
        }
    }

    public function test_another_total_over_there_gives_the_draft_back(): void
    {
        $id = $this->draft([new InvoiceLineInput('Premium 2027', 1, 49000, 260)]);

        $refusal = $this->transfer($id);

        self::assertInstanceOf(InvoiceTotalDiffers::class, $refusal);
        self::assertSame([50275, self::TOTAL_RAPPEN], [$refusal->ourRappen, $refusal->theirRappen]);
        $this->assertInvoice(['state' => 'draft', 'reference' => null, 'total_rappen' => 50275], $id);
        self::assertSame([], $this->invoicesElsewhere());
        self::assertSame(0, $this->billing->calls('issue'));
    }

    #[DataProvider('roundingDifferences')]
    public function test_one_rounding_step_is_accepted_and_their_total_taken(int $difference, string $state, int $total): void
    {
        $id = $this->draft();
        $this->connection->executeStatement('UPDATE billing_invoices SET total_rappen = total_rappen + ? WHERE id = ?', [$difference, $id]);

        $this->transfer($id);

        $this->assertInvoice(['state' => $state, 'total_rappen' => $total], $id);
    }

    /**
     * @return iterable<string, array{int, string, int}>
     */
    public static function roundingDifferences(): iterable
    {
        yield 'ours 5 more' => [5, 'open', self::TOTAL_RAPPEN];
        yield 'ours 5 less' => [-5, 'open', self::TOTAL_RAPPEN];
        yield 'ours 10 less' => [-10, 'draft', self::TOTAL_RAPPEN - 10];
    }

    #[DataProvider('unknownOutcomes')]
    public function test_after_an_unknown_outcome_a_repeat_ends_with_one_issued_invoice(string $method, bool $afterwards, int $issueCalls): void
    {
        $id = $this->draft();
        $this->dispatch(new PrepareCustomer($id, null, true, null));
        $this->dispatch(new BeginTransfer($id));
        $this->billing->failNext($method, BillingUnavailable::because('timeout'), $afterwards);

        $this->assertFails(BillingUnavailable::class, new CompleteTransfer($id));

        $this->assertInvoice(['state' => 'transferring', 'reference' => null, 'number' => null], $id);
        self::assertSame([['action' => 'created'], ['action' => 'customer_linked']], $this->audit($id));
        $this->assertFails(InvoiceNotInState::class, self::saveCommand($id, loadedAt: (string) strtotime('2027-01-04 09:00:00 UTC')));
        $this->assertFails(InvoiceNotInState::class, new DeleteInvoice($id));

        self::assertNull($this->transfer($id, createNew: false, linked: '1'));

        $this->assertInvoice(['state' => 'open', 'reference' => '1', 'number' => 'RE-00001', 'last_paid_on' => null], $id);
        self::assertSame([InvoiceState::Open], array_column($this->invoicesElsewhere(), 'state'));
        self::assertSame($issueCalls, $this->billing->calls('issue'));
        self::assertSame(0, $this->billing->calls('deleteDraft'));
    }

    /**
     * @return iterable<string, array{string, bool, int}>
     */
    public static function unknownOutcomes(): iterable
    {
        yield 'createDraft, not written' => ['createDraft', false, 1];
        yield 'createDraft, written' => ['createDraft', true, 1];
        yield 'issue, not written' => ['issue', false, 2];
        yield 'issue, written' => ['issue', true, 1];
    }

    public function test_an_invoice_paid_before_the_repeat_is_stored_as_paid_with_its_day(): void
    {
        $id = $this->draft();
        $this->dispatch(new PrepareCustomer($id, null, true, null));
        $this->dispatch(new BeginTransfer($id));
        $this->billing->failNext('issue', BillingUnavailable::because('timeout'), afterwards: true);
        $this->assertFails(BillingUnavailable::class, new CompleteTransfer($id));
        $this->elsewhere->recordPayment('1', self::TOTAL_RAPPEN, new \DateTimeImmutable('2027-01-20'));

        // Issued for certain by now, so a refusal here must not make it a draft.
        $this->billing->failNext('lastPaymentOn', BillingRequestRefused::because('no'));
        $this->assertFails(BillingRequestRefused::class, new CompleteTransfer($id));
        $this->assertInvoice(['state' => 'transferring'], $id);

        self::assertNull($this->transfer($id, createNew: false, linked: '1'));

        $this->assertInvoice(['state' => 'paid', 'paid_rappen' => self::TOTAL_RAPPEN, 'open_rappen' => 0, 'last_paid_on' => '2027-01-20'], $id);
    }

    /**
     * @param class-string<DomainException> $expected
     */
    #[DataProvider('failedCleanUps')]
    public function test_a_draft_that_cannot_be_deleted_over_there_stays_transferring(bool $issuedAfterAll, ?DomainException $deleteFailure, string $expected): void
    {
        $id = $this->draft();
        $this->dispatch(new PrepareCustomer($id, null, true, null));
        $this->dispatch(new BeginTransfer($id));
        $this->billing->failNext('issue', BillingRequestRefused::because('no'), $issuedAfterAll);
        if (null !== $deleteFailure) {
            $this->billing->failNext('deleteDraft', $deleteFailure);
        }

        $this->assertFails($expected, new CompleteTransfer($id));

        $this->assertInvoice(['state' => 'transferring', 'reference' => null], $id);
        self::assertSame(1, $this->billing->calls('deleteDraft'));

        self::assertNull($this->transfer($id, createNew: false, linked: '1'));
        $this->assertInvoice(['state' => 'open', 'reference' => '1'], $id);
        self::assertCount(1, $this->invoicesElsewhere());
    }

    /**
     * @return iterable<string, array{bool, ?DomainException, class-string<DomainException>}>
     */
    public static function failedCleanUps(): iterable
    {
        yield 'unavailable' => [false, BillingUnavailable::because('timeout'), BillingUnavailable::class];
        yield 'it was issued after all' => [true, null, BillingRequestRefused::class];
    }

    private function customerElsewhere(): string
    {
        return $this->elsewhere->createCustomer(new CustomerDetails('Alter Name', 'Altweg 9', '8000', 'Zürich', null))->reference;
    }

    private static function customerAsInvoiced(string $reference): Customer
    {
        return new Customer($reference, 'Schloss Beispiel AG', 'rechnung@example.ch', 'Schlossweg 1', '3000', 'Bern');
    }
}
