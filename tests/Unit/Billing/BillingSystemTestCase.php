<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Port\BillingSystem;
use App\Billing\ValueObject\Customer;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceDraft;
use App\Billing\ValueObject\InvoiceLine;
use App\Billing\ValueObject\InvoiceMail;
use App\Billing\ValueObject\InvoiceState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * What every adapter of the port must do. Each adapter has a subclass.
 */
abstract class BillingSystemTestCase extends TestCase
{
    public function test_a_created_customer_is_returned_and_found_by_a_part_of_the_name(): void
    {
        $billing = $this->billing();

        $customer = self::customer($billing);

        self::assertNotSame('', $customer->reference);
        self::assertSame('Schloss Seeblick AG', $customer->name);
        self::assertSame('info@seeblick.test', $customer->email);
        self::assertSame('Seeweg 5', $customer->street);
        self::assertSame('6003', $customer->postcode);
        self::assertSame('Luzern', $customer->city);
        self::assertEquals([$customer], $billing->searchCustomers('sEEbl'));
    }

    public function test_a_term_with_an_at_sign_finds_only_the_exact_email(): void
    {
        $billing = $this->billing();
        $customer = self::customer($billing);

        self::assertEquals([$customer], $billing->searchCustomers('info@seeblick.test'));
        self::assertSame([], $billing->searchCustomers('fo@seeblick.test'));
    }

    public function test_a_search_without_a_match_finds_nothing(): void
    {
        $billing = $this->billing();
        self::customer($billing);

        self::assertSame([], $billing->searchCustomers('Waldhaus'));
    }

    public function test_an_update_changes_name_and_address_and_keeps_the_email_when_it_is_null(): void
    {
        $billing = $this->billing();
        $reference = self::customer($billing)->reference;

        $updated = $billing->updateCustomer($reference, new CustomerDetails('Seeblick Events AG', 'Bergweg 7', '6004', 'Kriens', null));

        self::assertEquals(new Customer($reference, 'Seeblick Events AG', 'info@seeblick.test', 'Bergweg 7', '6004', 'Kriens'), $updated);
        self::assertEquals([$updated], $billing->searchCustomers('Seeblick Events'));
    }

    public function test_an_update_of_an_unknown_customer_is_refused(): void
    {
        $billing = $this->billing();

        $this->expectException(BillingRequestRefused::class);

        $billing->updateCustomer('999', self::details());
    }

    public function test_a_draft_has_a_number_the_total_with_vat_and_both_days(): void
    {
        $billing = $this->billing();

        $invoice = $billing->createDraft(self::draft(self::customer($billing)->reference));

        self::assertSame(InvoiceState::Draft, $invoice->state);
        self::assertNotSame('', $invoice->number);
        self::assertSame(52970, $invoice->totalRappen);
        self::assertSame(52970, $invoice->openRappen);
        self::assertSame('2027-02-01', $invoice->date->format('Y-m-d'));
        self::assertSame('2027-03-03', $invoice->dueOn->format('Y-m-d'));
    }

    public function test_lines_and_quantities_add_up(): void
    {
        $billing = $this->billing();
        $lines = [new InvoiceLine('Premium', 2, 10000), new InvoiceLine('Fotos', 2, 5000)];

        $invoice = $billing->createDraft(self::draft(self::customer($billing)->reference, lines: $lines));

        self::assertSame(32430, $invoice->totalRappen);
    }

    public function test_a_repeated_draft_gives_the_same_invoice(): void
    {
        $billing = $this->billing();
        $customer = self::customer($billing)->reference;

        $first = $billing->createDraft(self::draft($customer));

        self::assertEquals($first, $billing->createDraft(self::draft($customer)));
        self::assertNotSame($first->reference, $billing->createDraft(self::draft($customer, 'deal-2'))->reference);
    }

    public function test_a_draft_for_an_unknown_customer_is_refused(): void
    {
        $billing = $this->billing();

        $this->expectException(BillingRequestRefused::class);

        $billing->createDraft(self::draft('999'));
    }

    public function test_issuing_opens_the_invoice(): void
    {
        $billing = $this->billing();
        $draft = $billing->createDraft(self::draft(self::customer($billing)->reference));

        $issued = $billing->issue($draft->reference);

        self::assertSame(InvoiceState::Open, $issued->state);
        self::assertSame($draft->reference, $issued->reference);
        self::assertEquals($issued, $billing->invoice($draft->reference));
    }

    /**
     * @param \Closure(BillingSystem): mixed $call
     */
    #[DataProvider('callsWithAnUnknownInvoice')]
    public function test_an_unknown_invoice_is_refused(\Closure $call): void
    {
        $billing = $this->billing();

        $this->expectException(BillingRequestRefused::class);

        $call($billing);
    }

    /**
     * @return iterable<string, array{\Closure(BillingSystem): mixed}>
     */
    public static function callsWithAnUnknownInvoice(): iterable
    {
        foreach (['999', 'abc'] as $reference) {
            yield 'invoice '.$reference => [static fn (BillingSystem $billing) => $billing->invoice($reference)];
            yield 'issue '.$reference => [static fn (BillingSystem $billing) => $billing->issue($reference)];
            yield 'send '.$reference => [static fn (BillingSystem $billing) => $billing->send($reference, self::mail())];
            yield 'cancel '.$reference => [static fn (BillingSystem $billing) => $billing->cancel($reference)];
            yield 'delete '.$reference => [static fn (BillingSystem $billing) => $billing->deleteDraft($reference)];
            yield 'pdf '.$reference => [static fn (BillingSystem $billing) => $billing->pdf($reference)];
            yield 'payment '.$reference => [static fn (BillingSystem $billing) => $billing->lastPaymentOn($reference)];
        }
    }

    public function test_an_issued_invoice_can_be_sent(): void
    {
        $billing = $this->billing();
        $invoice = $billing->createDraft(self::draft(self::customer($billing)->reference));
        $billing->issue($invoice->reference);

        $this->expectNotToPerformAssertions();

        $billing->send($invoice->reference, self::mail());
    }

    public function test_several_invoices_are_read_and_an_unknown_one_is_left_out(): void
    {
        $billing = $this->billing();
        $customer = self::customer($billing)->reference;
        $first = $billing->createDraft(self::draft($customer));
        $billing->createDraft(self::draft($customer, 'deal-2'));
        $third = $billing->createDraft(self::draft($customer, 'deal-3'));

        self::assertEquals([$first, $third], $billing->invoices([$third->reference, $first->reference, '99999', 'demo-1']));
        self::assertSame([], $billing->invoices([]));
    }

    public function test_an_issued_invoice_can_be_cancelled(): void
    {
        $billing = $this->billing();
        $invoice = $billing->createDraft(self::draft(self::customer($billing)->reference));
        $billing->issue($invoice->reference);

        $cancelled = $billing->cancel($invoice->reference);

        self::assertSame(InvoiceState::Cancelled, $cancelled->state);
        self::assertEquals($cancelled, $billing->invoice($invoice->reference));
    }

    public function test_a_deleted_draft_can_be_created_again_as_a_new_invoice(): void
    {
        $billing = $this->billing();
        $draft = self::draft(self::customer($billing)->reference);
        $first = $billing->createDraft($draft);

        $billing->deleteDraft($first->reference);

        self::assertSame([], $billing->invoices([$first->reference]));
        self::assertNotSame($first->reference, $billing->createDraft($draft)->reference);
    }

    public function test_an_issued_invoice_cannot_be_deleted(): void
    {
        $billing = $this->billing();
        $invoice = $billing->createDraft(self::draft(self::customer($billing)->reference));
        $billing->issue($invoice->reference);

        $this->expectException(BillingRequestRefused::class);

        $billing->deleteDraft($invoice->reference);
    }

    public function test_an_invoice_has_a_pdf_and_no_payment_yet(): void
    {
        $billing = $this->billing();
        $invoice = $billing->createDraft(self::draft(self::customer($billing)->reference));

        self::assertStringStartsWith('%PDF-', $billing->pdf($invoice->reference));
        self::assertNull($billing->lastPaymentOn($invoice->reference));
    }

    abstract protected function billing(): BillingSystem;

    protected static function customer(BillingSystem $billing): Customer
    {
        return $billing->createCustomer(self::details());
    }

    /**
     * @param list<InvoiceLine>|null $lines
     */
    protected static function draft(string $customerReference, string $ownReference = 'deal-1', ?array $lines = null): InvoiceDraft
    {
        return new InvoiceDraft(
            $customerReference,
            $ownReference,
            'Premium-Eintrag 2027',
            $lines ?? [new InvoiceLine('Premium-Eintrag, 1 Jahr', 1, 49000)],
            new \DateTimeImmutable('2027-02-01'),
            new \DateTimeImmutable('2027-03-03'),
        );
    }

    protected static function mail(): InvoiceMail
    {
        return new InvoiceMail('info@seeblick.test', 'Rechnung', 'Guten Tag');
    }

    private static function details(): CustomerDetails
    {
        return new CustomerDetails('Schloss Seeblick AG', 'Seeweg 5', '6003', 'Luzern', 'info@seeblick.test');
    }
}
