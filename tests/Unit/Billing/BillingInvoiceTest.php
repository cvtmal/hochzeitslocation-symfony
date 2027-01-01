<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Entity\BillingInvoice;
use App\Billing\Exception\InvoiceNotInState;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceState;
use App\Billing\ValueObject\InvoiceStatus;
use App\Billing\ValueObject\InvoiceTotals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BillingInvoiceTest extends TestCase
{
    public function test_the_way_from_draft_to_paid(): void
    {
        $invoice = self::invoice(InvoiceStatus::Draft);
        $now = new \DateTimeImmutable('2027-01-05 10:00');

        $invoice->beginTransfer($now);
        self::assertSame(InvoiceStatus::Transferring, $invoice->state());
        $invoice->beginTransfer($now);

        $invoice->issued(self::answer(InvoiceState::Open), null, $now);
        self::assertSame([InvoiceStatus::Open, '7', 'RE-00007', 52975], [$invoice->state(), $invoice->reference(), $invoice->number(), $invoice->totals()->totalRappen]);
        self::assertSame([49000, 3969], [$invoice->totals()->netRappen, $invoice->totals()->vatRappen]);

        $invoice->sent('info@seeblick.test', $now);
        self::assertSame('info@seeblick.test', $invoice->sentTo());
        self::assertEquals($now, $invoice->sentAt());

        $paidOn = new \DateTimeImmutable('2027-01-20');
        $invoice->refreshed(self::answer(InvoiceState::Paid, 52975), $paidOn, $now);
        self::assertSame([InvoiceStatus::Paid, 52975, 0], [$invoice->state(), $invoice->paidRappen(), $invoice->openRappen()]);
        self::assertSame($paidOn, $invoice->lastPaidOn());
    }

    public function test_an_invoice_found_paid_at_the_transfer_has_the_day_of_its_payment(): void
    {
        $invoice = self::invoice(InvoiceStatus::Transferring);
        $paidOn = new \DateTimeImmutable('2027-01-20');

        $invoice->issued(self::answer(InvoiceState::Paid, 52975), $paidOn, new \DateTimeImmutable());

        self::assertSame($paidOn, $invoice->lastPaidOn());
    }

    public function test_a_refused_transfer_gives_an_editable_draft(): void
    {
        $invoice = self::invoice(InvoiceStatus::Transferring);

        $invoice->backToDraft(new \DateTimeImmutable());
        self::rewrite($invoice);

        self::assertSame('Neuer Titel', $invoice->title());
    }

    public function test_a_cancelled_answer_keeps_the_amounts(): void
    {
        $invoice = self::invoice(InvoiceStatus::Open);

        $invoice->refreshed(new Invoice('7', 'RE-00007', InvoiceState::Cancelled, 0, 0, 0, new \DateTimeImmutable(), new \DateTimeImmutable()), null, new \DateTimeImmutable());

        self::assertSame([InvoiceStatus::Cancelled, 52975], [$invoice->state(), $invoice->totals()->totalRappen]);
    }

    /**
     * @param \Closure(BillingInvoice): void $change
     */
    #[DataProvider('forbidden')]
    public function test_a_change_in_the_wrong_state_is_refused(InvoiceStatus $status, \Closure $change): void
    {
        $invoice = self::invoice($status);

        $this->expectException(InvoiceNotInState::class);

        $change($invoice);
    }

    /**
     * @return iterable<string, array{InvoiceStatus, \Closure(BillingInvoice): void}>
     */
    public static function forbidden(): iterable
    {
        $now = new \DateTimeImmutable();

        yield 'rewrite while transferring' => [InvoiceStatus::Transferring, self::rewrite(...)];
        yield 'rewrite when open' => [InvoiceStatus::Open, self::rewrite(...)];
        yield 'transfer twice' => [InvoiceStatus::Open, static fn (BillingInvoice $invoice) => $invoice->beginTransfer($now)];
        yield 'back to draft when open' => [InvoiceStatus::Open, static fn (BillingInvoice $invoice) => $invoice->backToDraft($now)];
        yield 'issued from draft' => [InvoiceStatus::Draft, static fn (BillingInvoice $invoice) => $invoice->issued(self::answer(InvoiceState::Open), null, $now)];
        yield 'sent while transferring' => [InvoiceStatus::Transferring, static fn (BillingInvoice $invoice) => $invoice->sent('a@b.test', $now)];
        yield 'sent when cancelled' => [InvoiceStatus::Cancelled, static fn (BillingInvoice $invoice) => $invoice->sent('a@b.test', $now)];
        yield 'refreshed while a draft' => [InvoiceStatus::Draft, static fn (BillingInvoice $invoice) => $invoice->refreshed(self::answer(InvoiceState::Open), null, $now)];
    }

    private static function rewrite(BillingInvoice $invoice): void
    {
        $invoice->rewrite($invoice->customer(), 'Neuer Titel', $invoice->issuedOn(), $invoice->dueOn(), $invoice->totals(), new \DateTimeImmutable());
    }

    private static function invoice(InvoiceStatus $status): BillingInvoice
    {
        $now = new \DateTimeImmutable('2027-01-04 09:00');
        $invoice = new BillingInvoice(
            '01941f29-7c00-7000-8000-000000000001',
            '01941f29-7c00-7000-8000-000000000002',
            null,
            new CustomerDetails('Schloss Seeblick AG', 'Seeweg 5', '6003', 'Luzern', null),
            'Paket Premium',
            new \DateTimeImmutable('2027-01-04'),
            new \DateTimeImmutable('2027-02-03'),
            new InvoiceTotals(49000, 3969, 52970),
            $now,
        );
        if (InvoiceStatus::Draft === $status) {
            return $invoice;
        }

        $invoice->beginTransfer($now);
        match ($status) {
            InvoiceStatus::Open => $invoice->issued(self::answer(InvoiceState::Open), null, $now),
            InvoiceStatus::Cancelled => $invoice->issued(self::answer(InvoiceState::Cancelled), null, $now),
            default => null,
        };

        return $invoice;
    }

    private static function answer(InvoiceState $state, int $paidRappen = 0): Invoice
    {
        return new Invoice('7', 'RE-00007', $state, 52975, $paidRappen, 52975 - $paidRappen, new \DateTimeImmutable('2027-01-04'), new \DateTimeImmutable('2027-02-03'));
    }
}
