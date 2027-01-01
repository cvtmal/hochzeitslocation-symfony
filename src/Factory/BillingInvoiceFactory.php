<?php

declare(strict_types=1);

namespace App\Factory;

use App\Billing\Entity\BillingInvoice;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Billing\ValueObject\InvoiceState;
use App\Billing\ValueObject\InvoiceTotals;
use App\Shared\Uid\EntityId;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * A draft of today for a Location that exists nowhere. It has no line and comes to zero; `withLines()` sets both. The
 * states follow each other as in real life: `issued()` first, then `sent()`, `paid()` or `cancelled()`. `$at` is when it
 * happened, now by default.
 *
 * @extends PersistentObjectFactory<BillingInvoice>
 */
final class BillingInvoiceFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return BillingInvoice::class;
    }

    /**
     * @param list<InvoiceLineInput> $lines
     */
    public function withLines(array $lines): self
    {
        return $this
            ->with(['totals' => InvoiceTotals::of($lines)])
            ->afterPersist(static function (BillingInvoice $invoice) use ($lines): void {
                foreach ($lines as $index => $line) {
                    BillingInvoiceLineFactory::createOne(['invoice' => $invoice, 'position' => $index + 1, 'line' => $line]);
                }
            });
    }

    public function issued(string $reference, string $number, ?\DateTimeImmutable $at = null): self
    {
        return $this->afterInstantiate(static function (BillingInvoice $invoice) use ($reference, $number, $at): void {
            $at ??= new \DateTimeImmutable();
            $invoice->beginTransfer($at);
            $invoice->issued(self::answer($invoice, $reference, $number, InvoiceState::Open), null, $at);
        });
    }

    public function sent(string $to, ?\DateTimeImmutable $at = null): self
    {
        return $this->afterInstantiate(static fn (BillingInvoice $invoice) => $invoice->sent($to, $at ?? new \DateTimeImmutable()));
    }

    /**
     * @param int|null $rappen null pays all of it
     */
    public function paid(\DateTimeImmutable $on, ?int $rappen = null, ?\DateTimeImmutable $at = null): self
    {
        return $this->afterInstantiate(static function (BillingInvoice $invoice) use ($on, $rappen, $at): void {
            $total = $invoice->totals()->totalRappen;
            $paid = $rappen ?? $total;
            $state = $paid < $total ? InvoiceState::PartlyPaid : InvoiceState::Paid;
            $invoice->refreshed(self::answer($invoice, $invoice->issuedReference(), (string) $invoice->number(), $state, $paid), $on, $at ?? new \DateTimeImmutable());
        });
    }

    public function cancelled(?\DateTimeImmutable $at = null): self
    {
        return $this->afterInstantiate(static fn (BillingInvoice $invoice) => $invoice->refreshed(
            self::answer($invoice, $invoice->issuedReference(), (string) $invoice->number(), InvoiceState::Cancelled),
            null,
            $at ?? new \DateTimeImmutable(),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaults(): array
    {
        $today = new \DateTimeImmutable('today', new \DateTimeZone('Europe/Zurich'));

        return [
            'id' => EntityId::generate(),
            'companyId' => EntityId::generate(),
            'dealId' => null,
            'customer' => new CustomerDetails('Schloss Beispiel AG', 'Schlossweg 1', '3000', 'Bern', 'rechnung@example.ch'),
            'title' => 'Paket Premium',
            'issuedOn' => $today,
            'dueOn' => $today->modify('+30 days'),
            'totals' => new InvoiceTotals(0, 0, 0),
            'now' => new \DateTimeImmutable(),
        ];
    }

    private static function answer(BillingInvoice $invoice, string $reference, string $number, InvoiceState $state, int $paidRappen = 0): Invoice
    {
        $total = $invoice->totals()->totalRappen;

        return new Invoice($reference, $number, $state, $total, $paidRappen, $total - $paidRappen, $invoice->issuedOn(), $invoice->dueOn());
    }
}
