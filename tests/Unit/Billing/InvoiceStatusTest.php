<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\ValueObject\InvoiceState;
use App\Billing\ValueObject\InvoiceStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoiceStatusTest extends TestCase
{
    #[DataProvider('rules')]
    public function test_what_a_state_allows(InvoiceStatus $status, bool $editable, bool $transferable, bool $issued, bool $sendable): void
    {
        self::assertSame([$editable, $transferable, $issued, $sendable], [$status->isEditable(), $status->isTransferable(), $status->isIssued(), $status->isSendable()]);
    }

    /**
     * @return iterable<string, array{InvoiceStatus, bool, bool, bool, bool}>
     */
    public static function rules(): iterable
    {
        yield 'draft' => [InvoiceStatus::Draft, true, true, false, false];
        yield 'transferring' => [InvoiceStatus::Transferring, false, true, false, false];
        yield 'open' => [InvoiceStatus::Open, false, false, true, true];
        yield 'partly paid' => [InvoiceStatus::PartlyPaid, false, false, true, true];
        yield 'paid' => [InvoiceStatus::Paid, false, false, true, true];
        yield 'cancelled' => [InvoiceStatus::Cancelled, false, false, true, false];
    }

    public function test_an_invoice_set_back_to_a_draft_over_there_stays_open(): void
    {
        self::assertSame(
            [InvoiceStatus::Open, InvoiceStatus::Open, InvoiceStatus::PartlyPaid, InvoiceStatus::Paid, InvoiceStatus::Cancelled],
            array_map(InvoiceStatus::fromSystem(...), InvoiceState::cases()),
        );
    }
}
