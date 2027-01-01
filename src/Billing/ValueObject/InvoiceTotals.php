<?php

declare(strict_types=1);

namespace App\Billing\ValueObject;

/**
 * What an invoice comes to, in Rappen: VAT per rate to the Rappen, the total to 5 Rappen, as the billing system rounds.
 */
final readonly class InvoiceTotals
{
    /** The rate of a new line. Stored lines keep theirs. */
    public const int VAT_BASIS_POINTS = 810;

    public function __construct(
        public int $netRappen,
        public int $vatRappen,
        public int $totalRappen,
    ) {
    }

    /**
     * @param list<InvoiceLineInput> $lines
     */
    public static function of(array $lines): self
    {
        $netByRate = [];
        foreach ($lines as $line) {
            $netByRate[$line->vatBasisPoints] = ($netByRate[$line->vatBasisPoints] ?? 0) + $line->quantity * $line->unitPriceRappen;
        }

        $net = array_sum($netByRate);
        $vat = 0;
        foreach ($netByRate as $basisPoints => $rateNet) {
            $vat += intdiv($rateNet * $basisPoints + 5000, 10000);
        }

        return new self($net, $vat, intdiv($net + $vat + 2, 5) * 5);
    }

    public function roundingRappen(): int
    {
        return $this->totalRappen - $this->netRappen - $this->vatRappen;
    }
}
