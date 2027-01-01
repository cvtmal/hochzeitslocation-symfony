<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Port\BillingSystem;
use App\Billing\ValueObject\InvoiceState;

final class InMemoryBillingSystemTest extends BillingSystemTestCase
{
    public function test_sending_a_draft_is_refused(): void
    {
        $billing = $this->billing();
        $invoice = $billing->createDraft(self::draft(self::customer($billing)->reference));

        $this->expectException(BillingRequestRefused::class);

        $billing->send($invoice->reference, self::mail());
    }

    public function test_payments_add_up_and_forbid_cancelling(): void
    {
        $billing = new InMemoryBillingSystem();
        $reference = $billing->createDraft(self::draft(self::customer($billing)->reference))->reference;
        $billing->issue($reference);

        $billing->recordPayment($reference, 20000, new \DateTimeImmutable('2027-02-10'));
        self::assertSame([InvoiceState::PartlyPaid, 20000, 32970], [$billing->invoice($reference)->state, $billing->invoice($reference)->paidRappen, $billing->invoice($reference)->openRappen]);

        $billing->recordPayment($reference, 32970, new \DateTimeImmutable('2027-02-20'));
        self::assertSame(InvoiceState::Paid, $billing->invoice($reference)->state);
        self::assertSame('2027-02-20', $billing->lastPaymentOn($reference)?->format('Y-m-d'));

        $this->expectException(BillingRequestRefused::class);
        $billing->cancel($reference);
    }

    protected function billing(): BillingSystem
    {
        return new InMemoryBillingSystem();
    }
}
