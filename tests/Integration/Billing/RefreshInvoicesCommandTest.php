<?php

declare(strict_types=1);

namespace App\Tests\Integration\Billing;

use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\Entity\BillingInvoice;
use App\Billing\Exception\BillingUnavailable;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\Invoice;
use App\Billing\ValueObject\InvoiceDraft;
use App\Billing\ValueObject\InvoiceLine;
use App\Billing\ValueObject\InvoiceState;
use App\Billing\ValueObject\InvoiceTotals;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\RollsBackDatabase;
use App\Tests\Support\Billing\ScriptedBillingSystem;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `app:billing:refresh-invoices` (#113): a good night under `--quiet` prints nothing, a failure or an unknown invoice
 * prints its line and exits 1.
 */
final class RefreshInvoicesCommandTest extends KernelTestCase
{
    use ClockSensitiveTrait;
    use RollsBackDatabase {
        setUp as rollBackSetUp;
    }

    private const int TOTAL_RAPPEN = 52970;

    private InMemoryBillingSystem $elsewhere;
    private ScriptedBillingSystem $billing;

    protected function setUp(): void
    {
        $this->rollBackSetUp();
        self::mockTime('2027-02-01 02:15:00 UTC');

        $this->elsewhere = new InMemoryBillingSystem();
        $this->billing = new ScriptedBillingSystem($this->elsewhere);
        self::getContainer()->set(InMemoryBillingSystem::class, $this->billing);
    }

    public function test_without_an_open_invoice_it_is_silent_and_asks_nobody(): void
    {
        $this->em->persist($this->draft());
        $this->em->flush();
        $paid = $this->issueElsewhere();
        $this->elsewhere->recordPayment($paid->reference, self::TOTAL_RAPPEN, new \DateTimeImmutable('2027-01-20'));
        $this->store($this->elsewhere->invoice($paid->reference));

        [$status, $output] = $this->refresh(OutputInterface::VERBOSITY_QUIET);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('', $output);
        self::assertSame(0, $this->billing->totalCalls());
    }

    public function test_a_paid_invoice_is_stored_with_the_day_of_the_payment(): void
    {
        $invoice = $this->issueElsewhere();
        $id = $this->store($invoice);
        $this->elsewhere->recordPayment($invoice->reference, self::TOTAL_RAPPEN, new \DateTimeImmutable('2027-01-29'));

        [$status, $output] = $this->refresh(OutputInterface::VERBOSITY_QUIET);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('', $output);
        self::assertSame(['state' => 'paid', 'paid_rappen' => self::TOTAL_RAPPEN, 'open_rappen' => 0, 'last_paid_on' => '2027-01-29'], $this->row($id));
        self::assertSame(1, $this->billing->calls('invoices'));
    }

    public function test_a_person_at_the_console_gets_the_count(): void
    {
        $this->store($this->issueElsewhere());

        [$status, $output] = $this->refresh();

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('Open invoices refreshed, 0 not found.', trim($output));
    }

    public function test_an_unavailable_system_prints_its_line_and_exits_1(): void
    {
        $invoice = $this->issueElsewhere();
        $id = $this->store($invoice);
        $this->elsewhere->recordPayment($invoice->reference, self::TOTAL_RAPPEN, new \DateTimeImmutable('2027-01-29'));
        $this->billing->failNext('invoices', BillingUnavailable::because('HTTP 503'));

        [$status, $output] = $this->refresh(OutputInterface::VERBOSITY_QUIET);

        self::assertSame(Command::FAILURE, $status);
        self::assertSame('The billing system is not available: HTTP 503', trim($output));
        self::assertSame(['state' => 'open', 'paid_rappen' => 0, 'open_rappen' => self::TOTAL_RAPPEN, 'last_paid_on' => null], $this->row($id));
    }

    public function test_an_unknown_invoice_is_named_and_the_others_are_stored(): void
    {
        $unknown = $this->store(new Invoice(
            '99',
            'RE-00099',
            InvoiceState::Open,
            self::TOTAL_RAPPEN,
            0,
            self::TOTAL_RAPPEN,
            new \DateTimeImmutable('2027-01-04'),
            new \DateTimeImmutable('2027-02-03'),
        ));
        $invoice = $this->issueElsewhere();
        $known = $this->store($invoice);
        $this->elsewhere->recordPayment($invoice->reference, self::TOTAL_RAPPEN, new \DateTimeImmutable('2027-01-29'));

        [$status, $output] = $this->refresh(OutputInterface::VERBOSITY_QUIET);

        self::assertSame(Command::FAILURE, $status);
        self::assertSame('RE-00099: not in the billing system any more.', trim($output));
        self::assertSame('open', $this->row($unknown)['state']);
        self::assertSame('paid', $this->row($known)['state']);
        self::assertSame('2027-01-29', $this->row($known)['last_paid_on']);
    }

    private function issueElsewhere(): Invoice
    {
        $customer = $this->elsewhere->createCustomer(self::customer());
        $draft = $this->elsewhere->createDraft(new InvoiceDraft(
            $customer->reference,
            self::customer(),
            EntityId::generate(),
            'Premium 2027',
            [new InvoiceLine('Premium 2027', 1, 49000)],
            new \DateTimeImmutable('2027-01-04'),
            new \DateTimeImmutable('2027-02-03'),
        ));

        return $this->elsewhere->issue($draft->reference);
    }

    /**
     * Our row, as the transfer leaves it behind.
     */
    private function store(Invoice $answer): string
    {
        $now = new \DateTimeImmutable('2027-01-04 09:00:00 UTC');
        $invoice = $this->draft();
        $invoice->beginTransfer($now);
        $invoice->issued($answer, $answer->paidRappen > 0 ? new \DateTimeImmutable('2027-01-20') : null, $now);
        $this->em->persist($invoice);
        $this->em->flush();

        return $invoice->id();
    }

    private function draft(): BillingInvoice
    {
        return new BillingInvoice(
            EntityId::generate(),
            EntityId::generate(),
            null,
            self::customer(),
            'Premium 2027',
            new \DateTimeImmutable('2027-01-04'),
            new \DateTimeImmutable('2027-02-03'),
            new InvoiceTotals(49000, 3969, self::TOTAL_RAPPEN),
            new \DateTimeImmutable('2027-01-04 09:00:00 UTC'),
        );
    }

    private static function customer(): CustomerDetails
    {
        return new CustomerDetails('Schloss Beispiel AG', 'Schlossweg 1', '3000', 'Bern', 'rechnung@example.ch');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $id): array
    {
        $row = $this->connection->fetchAssociative('SELECT state, paid_rappen, open_rappen, last_paid_on FROM billing_invoices WHERE id = ?', [$id]);
        self::assertIsArray($row);

        return $row;
    }

    /**
     * @return array{int, string}
     */
    private function refresh(int $verbosity = OutputInterface::VERBOSITY_NORMAL): array
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:billing:refresh-invoices'));
        $status = $tester->execute([], ['verbosity' => $verbosity]);

        return [$status, $tester->getDisplay()];
    }
}
