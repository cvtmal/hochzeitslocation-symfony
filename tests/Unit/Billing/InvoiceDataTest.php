<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\Form\InvoiceData;
use App\Billing\Form\InvoiceLineData;
use App\Billing\ReadModel\InvoiceRecord;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoicePrefill;
use App\Billing\ValueObject\InvoiceStatus;
use App\Billing\ValueObject\InvoiceTotals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoiceDataTest extends TestCase
{
    public function test_a_new_invoice_is_dated_today_in_zurich_and_due_in_30_days(): void
    {
        $data = InvoiceData::fromPrefill(self::prefill(), new \DateTimeImmutable('2027-01-31 23:30:00 UTC'));

        self::assertSame(['2027-02-01', '2027-03-03'], [$data->issuedOn, $data->dueOn]);
    }

    public function test_the_line_of_a_deal_is_followed_by_three_free_rows(): void
    {
        $data = InvoiceData::fromPrefill(self::prefill('Paket Premium', 120000), new \DateTimeImmutable());

        self::assertCount(4, $data->lines);
        self::assertSame(['Paket Premium', 1, 120000], [$data->lines[0]->text, $data->lines[0]->quantity, $data->lines[0]->unitPrice]);
        self::assertTrue($data->lines[1]->isBlank());
        self::assertCount(3, InvoiceData::fromPrefill(self::prefill(), new \DateTimeImmutable())->lines);
    }

    /**
     * @param int<0, max> $stored
     */
    #[DataProvider('rowCounts')]
    public function test_the_number_of_rows(int $stored, int $posted, int $expected): void
    {
        $record = self::record(array_fill(0, $stored, new InvoiceLineInput('Paket', 1, 100)));

        self::assertCount($expected, InvoiceData::fromRecord($record, $posted)->lines);
    }

    /**
     * @return iterable<string, array{int, int, int}>
     */
    public static function rowCounts(): iterable
    {
        yield 'three free ones' => [2, 0, 5];
        yield 'never above 20' => [18, 0, 20];
        yield 'no free one left' => [20, 0, 20];
        yield 'as many as were posted' => [1, 8, 8];
        yield 'posted without end' => [1, 5000, 20];
    }

    public function test_a_change_keeps_the_rate_of_a_stored_line_and_drops_an_emptied_one(): void
    {
        $record = self::record([new InvoiceLineInput('Alt', 1, 100, 770), new InvoiceLineInput('Weg', 2, 200), new InvoiceLineInput('Bleibt', 3, 300)]);
        $data = InvoiceData::fromRecord($record);
        $data->lines[1]->text = null;
        $data->lines[1]->unitPrice = null;

        $command = $data->toChange($record);

        self::assertEquals([new InvoiceLineInput('Alt', 1, 100, 770), new InvoiceLineInput('Bleibt', 3, 300)], $command->lines);
        self::assertSame([$record->id, $record->companyId, $record->dealId, '1700000000'], [$command->id, $command->companyId, $command->dealId, $command->loadedAt]);
    }

    public function test_a_new_invoice_has_no_token_and_takes_company_and_deal_from_the_prefill(): void
    {
        $data = InvoiceData::fromPrefill(self::prefill('Paket', 0), new \DateTimeImmutable('2027-01-04 09:00:00 UTC'));

        $command = $data->toCreate('id', self::prefill());

        self::assertSame(['id', 'company', 'deal', null], [$command->id, $command->companyId, $command->dealId, $command->loadedAt]);
        self::assertSame(['2027-01-04', '2027-02-03'], [$command->issuedOn->format('Y-m-d'), $command->dueOn->format('Y-m-d')]);
        self::assertEquals([new InvoiceLineInput('Paket', 1, 0)], $command->lines);
    }

    public function test_it_matches_the_record_it_was_filled_from(): void
    {
        $record = self::record([new InvoiceLineInput('10', 1, 100)]);

        self::assertTrue(InvoiceData::fromRecord($record)->matches($record));
    }

    /**
     * @param \Closure(InvoiceData): void $change
     */
    #[DataProvider('changes')]
    public function test_any_change_is_noticed(\Closure $change): void
    {
        $record = self::record([new InvoiceLineInput('10', 1, 100)]);
        $data = InvoiceData::fromRecord($record);
        $change($data);

        self::assertFalse($data->matches($record));
    }

    /**
     * @return iterable<string, array{\Closure(InvoiceData): void}>
     */
    public static function changes(): iterable
    {
        yield 'name' => [static function (InvoiceData $data): void { $data->customerName = 'Anders'; }];
        yield 'e-mail removed' => [static function (InvoiceData $data): void { $data->customerEmail = null; }];
        yield 'title' => [static function (InvoiceData $data): void { $data->title = 'Anders'; }];
        yield 'date' => [static function (InvoiceData $data): void { $data->issuedOn = '2027-01-05'; }];
        yield 'due date' => [static function (InvoiceData $data): void { $data->dueOn = '2027-02-04'; }];
        yield 'a text that is the same number' => [static function (InvoiceData $data): void { $data->lines[0]->text = '1e1'; }];
        yield 'quantity' => [static function (InvoiceData $data): void { $data->lines[0]->quantity = 2; }];
        yield 'price' => [static function (InvoiceData $data): void { $data->lines[0]->unitPrice = 101; }];
        yield 'a further line' => [static function (InvoiceData $data): void { $data->lines[1]->text = 'Neu'; }];
    }

    public function test_a_row_with_only_a_quantity_is_blank(): void
    {
        $line = new InvoiceLineData();
        $line->quantity = 5;
        self::assertTrue($line->isBlank());

        $line->unitPrice = 0;
        self::assertFalse($line->isBlank());
    }

    private static function prefill(?string $lineText = null, ?int $unitPriceRappen = null): InvoicePrefill
    {
        return new InvoicePrefill('company', 'deal', 'Seeblick Events AG', 'Seestrasse 1', '8000', 'Zürich', null, 'Paket', $lineText, $unitPriceRappen);
    }

    /**
     * @param list<InvoiceLineInput> $lines
     */
    private static function record(array $lines): InvoiceRecord
    {
        return new InvoiceRecord(
            id: 'id',
            companyId: 'company',
            dealId: 'deal',
            status: InvoiceStatus::Draft,
            overdue: false,
            number: null,
            reference: null,
            title: 'Paket Premium',
            customer: new CustomerDetails('Seeblick Events AG', 'Seestrasse 1', '8000', 'Zürich', 'info@seeblick.example.ch'),
            customerReference: null,
            issuedOn: new \DateTimeImmutable('2027-01-04'),
            dueOn: new \DateTimeImmutable('2027-02-03'),
            totals: new InvoiceTotals(0, 0, 0),
            paidRappen: 0,
            openRappen: null,
            lastPaidOn: null,
            sentAt: null,
            sentTo: null,
            refreshedAt: null,
            loadedAt: '1700000000',
            lines: $lines,
        );
    }
}
