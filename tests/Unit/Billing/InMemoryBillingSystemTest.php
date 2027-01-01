<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Port\BillingSystem;

final class InMemoryBillingSystemTest extends BillingSystemTestCase
{
    public function test_sending_a_draft_is_refused(): void
    {
        $billing = $this->billing();
        $invoice = $billing->createDraft(self::draft(self::customer($billing)->reference));

        $this->expectException(BillingRequestRefused::class);

        $billing->send($invoice->reference, self::mail());
    }

    protected function billing(): BillingSystem
    {
        return new InMemoryBillingSystem();
    }
}
