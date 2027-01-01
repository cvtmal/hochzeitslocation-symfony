<?php

declare(strict_types=1);

namespace App\Tests\Support\Billing;

use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\Command\BeginTransfer;
use App\Billing\Command\CompleteTransfer;
use App\Billing\Command\PrepareCustomer;
use App\Billing\Command\SaveInvoice;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Shared\Exception\DomainException;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\HandledStamp;

/**
 * A KernelTestCase that sends the invoice commands through the real `command.bus`, at 2027-01-04 09:00 UTC, with
 * {@see ScriptedBillingSystem} as the billing system. Results are read with SQL, never from an entity.
 */
trait RunsInvoiceCommands
{
    use ClockSensitiveTrait;
    use RollsBackDatabase {
        setUp as private openTransaction;
    }

    private const string COMPANY = '0194a000-0000-7000-8000-000000000001';
    private const string DEAL = '0194a000-0000-7000-8000-000000000002';

    /** One line of CHF 490.00 with 8.1 % VAT, rounded to 5 Rappen. */
    private const int TOTAL_RAPPEN = 52970;

    private InMemoryBillingSystem $elsewhere;
    private ScriptedBillingSystem $billing;

    protected function setUp(): void
    {
        $this->openTransaction();
        self::mockTime('2027-01-04 09:00:00 UTC');

        $this->elsewhere = new InMemoryBillingSystem();
        $this->billing = new ScriptedBillingSystem($this->elsewhere);
        self::getContainer()->set(InMemoryBillingSystem::class, $this->billing);
    }

    /**
     * What the handler returned.
     */
    private function dispatch(object $command): mixed
    {
        $bus = self::getContainer()->get(MessageBusInterface::class);
        self::assertInstanceOf(MessageBusInterface::class, $bus);

        return $bus->dispatch($command)->last(HandledStamp::class)?->getResult();
    }

    /**
     * @param class-string<DomainException> $expected
     */
    private function assertFails(string $expected, object $command): void
    {
        try {
            $this->dispatch($command);
        } catch (HandlerFailedException $failure) {
            self::assertInstanceOf($expected, $failure->getPrevious());

            return;
        } finally {
            // The request ends here: the next one loads what the database has, not what the rollback left in memory.
            $this->em->clear();
        }

        self::fail(\sprintf('%s was not refused.', $command::class));
    }

    /**
     * @param list<InvoiceLineInput>|null $lines
     */
    private static function saveCommand(string $id, ?array $lines = null, ?string $loadedAt = null): SaveInvoice
    {
        return new SaveInvoice(
            $id,
            self::COMPANY,
            self::DEAL,
            new CustomerDetails('Schloss Beispiel AG', 'Schlossweg 1', '3000', 'Bern', 'rechnung@example.ch'),
            'Premium 2027',
            new \DateTimeImmutable('2027-01-04'),
            new \DateTimeImmutable('2027-02-03'),
            $lines ?? [new InvoiceLineInput('Premium 2027', 1, 49000)],
            $loadedAt,
        );
    }

    /**
     * @param list<InvoiceLineInput>|null $lines
     */
    private function draft(?array $lines = null): string
    {
        $id = EntityId::generate();
        $this->dispatch(self::saveCommand($id, $lines));

        return $id;
    }

    /**
     * The three steps in one request, as the button sends them. Returns the refusal, or null.
     */
    private function transfer(string $id, ?string $chosen = null, bool $createNew = true, ?string $linked = null): mixed
    {
        $this->em->clear();
        $this->dispatch(new PrepareCustomer($id, $chosen, $createNew, $linked));
        $this->dispatch(new BeginTransfer($id));

        return $this->dispatch(new CompleteTransfer($id));
    }

    /**
     * @param array<string, int|string|null> $expected by column or SQL expression
     */
    private function assertInvoice(array $expected, string $id): void
    {
        $row = $this->connection->fetchNumeric(\sprintf('SELECT %s FROM billing_invoices WHERE id = ?', implode(', ', array_keys($expected))), [$id]);
        self::assertIsArray($row);
        self::assertSame($expected, array_combine(array_keys($expected), $row));
    }

    /**
     * The reference of the customer that the Location is linked to.
     */
    private function linkedCustomer(): ?string
    {
        $reference = $this->connection->fetchOne('SELECT reference FROM billing_customers WHERE company_id = ?', [self::COMPANY]);

        return \is_string($reference) ? $reference : null;
    }

    /**
     * @return list<Invoice>
     */
    private function invoicesElsewhere(): array
    {
        return $this->elsewhere->invoices(array_map(strval(...), range(1, 9)));
    }

    /**
     * @return list<array<string, mixed>> the `changes` of the audit rows, in their order
     */
    private function audit(string $id): array
    {
        return array_map(
            static fn (string $changes): array => json_decode($changes, true, flags: \JSON_THROW_ON_ERROR),
            $this->connection->fetchFirstColumn("SELECT changes FROM admin_audit_log WHERE subject_type = 'invoice' AND subject_id = ? ORDER BY id", [$id]),
        );
    }
}
