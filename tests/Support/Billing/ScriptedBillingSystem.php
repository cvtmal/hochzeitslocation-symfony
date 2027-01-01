<?php

declare(strict_types=1);

namespace App\Tests\Support\Billing;

use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\Port\BillingSystem;
use App\Billing\ValueObject\ConnectionCheck;
use App\Billing\ValueObject\Customer;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceDraft;
use App\Billing\ValueObject\InvoiceMail;
use App\Shared\Exception\DomainException;

/**
 * The in-memory system with failures on demand and a count of the calls. Set it in the container under the id
 * {@see InMemoryBillingSystem} before anything uses the port. Calls made on the inner system are not counted.
 */
final class ScriptedBillingSystem implements BillingSystem
{
    /** @var array<string, int> */
    private array $calls = [];

    /** @var array<string, list<array{DomainException, bool}>> */
    private array $failures = [];

    public function __construct(private readonly InMemoryBillingSystem $inner)
    {
    }

    /**
     * Failures of the same method queue up, one per call.
     *
     * @param bool $afterwards the inner call happens first: the timeout whose write went through
     */
    public function failNext(string $method, DomainException $with, bool $afterwards = false): void
    {
        self::assertKnown($method);
        $this->failures[$method][] = [$with, $afterwards];
    }

    /**
     * Failed calls count too.
     */
    public function calls(string $method): int
    {
        self::assertKnown($method);

        return $this->calls[$method] ?? 0;
    }

    public function totalCalls(): int
    {
        return array_sum($this->calls);
    }

    public function check(): ConnectionCheck
    {
        return $this->call(__FUNCTION__, fn (): ConnectionCheck => $this->inner->check());
    }

    public function searchCustomers(string $nameOrEmail): array
    {
        return $this->call(__FUNCTION__, fn (): array => $this->inner->searchCustomers($nameOrEmail));
    }

    public function createCustomer(CustomerDetails $details): Customer
    {
        return $this->call(__FUNCTION__, fn (): Customer => $this->inner->createCustomer($details));
    }

    public function updateCustomer(string $reference, CustomerDetails $details): Customer
    {
        return $this->call(__FUNCTION__, fn (): Customer => $this->inner->updateCustomer($reference, $details));
    }

    public function createDraft(InvoiceDraft $draft): Invoice
    {
        return $this->call(__FUNCTION__, fn (): Invoice => $this->inner->createDraft($draft));
    }

    public function invoice(string $reference): Invoice
    {
        return $this->call(__FUNCTION__, fn (): Invoice => $this->inner->invoice($reference));
    }

    public function invoices(array $references): array
    {
        return $this->call(__FUNCTION__, fn (): array => $this->inner->invoices($references));
    }

    public function issue(string $reference): Invoice
    {
        return $this->call(__FUNCTION__, fn (): Invoice => $this->inner->issue($reference));
    }

    public function send(string $reference, InvoiceMail $mail): void
    {
        $this->call(__FUNCTION__, function () use ($reference, $mail): void {
            $this->inner->send($reference, $mail);
        });
    }

    public function cancel(string $reference): Invoice
    {
        return $this->call(__FUNCTION__, fn (): Invoice => $this->inner->cancel($reference));
    }

    public function deleteDraft(string $reference): void
    {
        $this->call(__FUNCTION__, function () use ($reference): void {
            $this->inner->deleteDraft($reference);
        });
    }

    public function pdf(string $reference): string
    {
        return $this->call(__FUNCTION__, fn (): string => $this->inner->pdf($reference));
    }

    public function lastPaymentOn(string $reference): ?\DateTimeImmutable
    {
        return $this->call(__FUNCTION__, fn (): ?\DateTimeImmutable => $this->inner->lastPaymentOn($reference));
    }

    /**
     * @template T
     *
     * @param \Closure(): T $inner
     *
     * @return T
     */
    private function call(string $method, \Closure $inner): mixed
    {
        $this->calls[$method] = ($this->calls[$method] ?? 0) + 1;

        $failures = $this->failures[$method] ?? [];
        $failure = array_shift($failures);
        $this->failures[$method] = $failures;
        if (null === $failure) {
            return $inner();
        }

        [$exception, $afterwards] = $failure;
        if ($afterwards) {
            $inner();
        }

        throw $exception;
    }

    private static function assertKnown(string $method): void
    {
        if (!\in_array($method, get_class_methods(BillingSystem::class), true)) {
            throw new \InvalidArgumentException(\sprintf('The billing port has no method "%s".', $method));
        }
    }
}
