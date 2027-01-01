<?php

declare(strict_types=1);

namespace App\Billing\Adapter\InMemory;

use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Port\BillingSystem;
use App\Billing\ValueObject\ConnectionCheck;
use App\Billing\ValueObject\Customer;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceDraft;
use App\Billing\ValueObject\InvoiceMail;
use App\Billing\ValueObject\InvoiceState;

/**
 * For the tests of the port's callers.
 */
final class InMemoryBillingSystem implements BillingSystem
{
    private const float VAT_FACTOR = 1.081;

    /** @var array<array-key, Customer> */
    private array $customers = [];

    /** @var array<array-key, Invoice> */
    private array $invoices = [];

    /** @var array<array-key, string> */
    private array $referenceByOwnReference = [];

    /** @var array<array-key, \DateTimeImmutable> the latest payment */
    private array $paidOn = [];

    private int $created = 0;

    public function check(): ConnectionCheck
    {
        return new ConnectionCheck('In memory', 'Test user', []);
    }

    public function searchCustomers(string $nameOrEmail): array
    {
        $term = mb_strtolower($nameOrEmail);
        $byEmail = str_contains($term, '@');

        return array_values(array_filter(
            $this->customers,
            static fn (Customer $customer): bool => $byEmail
                ? mb_strtolower($customer->email ?? '') === $term
                : str_contains(mb_strtolower($customer->name), $term),
        ));
    }

    public function createCustomer(CustomerDetails $details): Customer
    {
        return $this->store((string) (\count($this->customers) + 1), $details, $details->email);
    }

    public function updateCustomer(string $reference, CustomerDetails $details): Customer
    {
        $stored = $this->customers[$reference] ?? throw BillingRequestRefused::notFound();

        return $this->store($reference, $details, $details->email ?? $stored->email);
    }

    public function createDraft(InvoiceDraft $draft): Invoice
    {
        $existing = $this->referenceByOwnReference[$draft->ownReference] ?? null;
        if (null !== $existing) {
            return $this->invoice($existing);
        }
        if (!isset($this->customers[$draft->customerReference])) {
            throw BillingRequestRefused::notFound();
        }

        $netRappen = 0;
        foreach ($draft->lines as $line) {
            $netRappen += $line->quantity * $line->unitPriceRappen;
        }
        $totalRappen = 5 * (int) round($netRappen * self::VAT_FACTOR / 5);

        $reference = (string) ++$this->created;
        $this->referenceByOwnReference[$draft->ownReference] = $reference;

        return $this->invoices[$reference] = new Invoice(
            $reference,
            \sprintf('RE-%05d', $this->created),
            InvoiceState::Draft,
            $totalRappen,
            0,
            $totalRappen,
            $draft->date,
            $draft->dueOn,
        );
    }

    public function invoice(string $reference): Invoice
    {
        return $this->invoices[$reference] ?? throw BillingRequestRefused::notFound();
    }

    public function invoices(array $references): array
    {
        return array_values(array_intersect_key($this->invoices, array_flip($references)));
    }

    public function issue(string $reference): Invoice
    {
        return $this->put($this->invoice($reference), InvoiceState::Open, 0);
    }

    public function send(string $reference, InvoiceMail $mail): void
    {
        if (InvoiceState::Draft === $this->invoice($reference)->state) {
            throw BillingRequestRefused::because('Issue the invoice before sending it.');
        }
    }

    public function cancel(string $reference): Invoice
    {
        $invoice = $this->invoice($reference);
        if (InvoiceState::Draft === $invoice->state || $invoice->paidRappen > 0) {
            throw BillingRequestRefused::because('Only an issued invoice without a payment can be cancelled.');
        }

        return $this->put($invoice, InvoiceState::Cancelled, 0);
    }

    public function deleteDraft(string $reference): void
    {
        if (InvoiceState::Draft !== $this->invoice($reference)->state) {
            throw BillingRequestRefused::because('It is not a draft any more.');
        }

        unset($this->invoices[$reference]);
        $this->referenceByOwnReference = array_filter($this->referenceByOwnReference, static fn (string $kept): bool => $kept !== $reference);
    }

    public function pdf(string $reference): string
    {
        return "%PDF-1.4\n".$this->invoice($reference)->number;
    }

    public function lastPaymentOn(string $reference): ?\DateTimeImmutable
    {
        $this->invoice($reference);

        return $this->paidOn[$reference] ?? null;
    }

    /**
     * Not part of the port: somebody books a payment over there.
     */
    public function recordPayment(string $reference, int $rappen, \DateTimeImmutable $on): void
    {
        $invoice = $this->invoice($reference);
        $paid = $invoice->paidRappen + $rappen;

        $this->put($invoice, $paid < $invoice->totalRappen ? InvoiceState::PartlyPaid : InvoiceState::Paid, $paid);
        $this->paidOn[$reference] = max($on, $this->paidOn[$reference] ?? $on);
    }

    private function put(Invoice $invoice, InvoiceState $state, int $paidRappen): Invoice
    {
        return $this->invoices[$invoice->reference] = new Invoice(
            $invoice->reference,
            $invoice->number,
            $state,
            $invoice->totalRappen,
            $paidRappen,
            $invoice->totalRappen - $paidRappen,
            $invoice->date,
            $invoice->dueOn,
        );
    }

    private function store(string $reference, CustomerDetails $details, ?string $email): Customer
    {
        return $this->customers[$reference] = new Customer(
            $reference,
            $details->name,
            $email,
            $details->street,
            $details->postcode,
            $details->city,
        );
    }
}
