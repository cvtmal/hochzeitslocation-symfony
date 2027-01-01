<?php

declare(strict_types=1);

namespace App\Tests\Unit\Billing;

use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceTotals;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InvoiceTotalsTest extends TestCase
{
    /**
     * @param list<InvoiceLineInput> $lines
     */
    #[DataProvider('invoices')]
    public function test_net_vat_total_and_rounding(array $lines, int $net, int $vat, int $total, int $rounding): void
    {
        $totals = InvoiceTotals::of($lines);

        self::assertSame([$net, $vat, $total, $rounding], [$totals->netRappen, $totals->vatRappen, $totals->totalRappen, $totals->roundingRappen()]);
    }

    /**
     * @return iterable<string, array{list<InvoiceLineInput>, int, int, int, int}>
     */
    public static function invoices(): iterable
    {
        yield 'nothing to round' => [[new InvoiceLineInput('Premium', 1, 100000)], 100000, 8100, 108100, 0];
        yield 'rounded up' => [[new InvoiceLineInput('Premium', 1, 49000), new InvoiceLineInput('Foto', 1, 99)], 49099, 3977, 53075, -1];
        yield 'rounded down by one' => [[new InvoiceLineInput('Premium', 1, 10010)], 10010, 811, 10820, -1];
        yield 'rounded up by two' => [[new InvoiceLineInput('Premium', 1, 10002)], 10002, 810, 10810, -2];
        yield 'rounded up by one' => [[new InvoiceLineInput('Premium', 1, 10004)], 10004, 810, 10815, 1];
        yield 'quantities' => [[new InvoiceLineInput('Premium', 2, 10000), new InvoiceLineInput('Foto', 3, 5000)], 35000, 2835, 37835, 0];
        yield 'two rates' => [[new InvoiceLineInput('Premium', 1, 10000), new InvoiceLineInput('Buch', 1, 10000, 260)], 20000, 1070, 21070, 0];
        yield 'free' => [[new InvoiceLineInput('Gratis', 1, 0)], 0, 0, 0, 0];
    }
}
