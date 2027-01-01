<?php

declare(strict_types=1);

namespace App\Tests\Support\Billing;

use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Billing\Command\BeginTransfer;
use App\Billing\Command\CompleteTransfer;
use App\Billing\Command\PrepareCustomer;
use App\Billing\Command\SaveInvoice;
use App\Billing\ValueObject\CustomerDetails;
use App\Billing\ValueObject\InvoiceLineInput;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A WebTestCase with an admin logged in and {@see ScriptedBillingSystem} as the billing system. The client does not
 * reboot, so what the in-memory system holds lasts for the test.
 */
trait ShowsInvoiceScreens
{
    use AdminSession {
        setUp as private openSession;
    }

    private const string COMPANY = '0194a000-0000-7000-8000-000000000001';

    private InMemoryBillingSystem $elsewhere;
    private ScriptedBillingSystem $billing;

    protected function setUp(): void
    {
        $this->openSession();

        $this->elsewhere = new InMemoryBillingSystem();
        $this->billing = new ScriptedBillingSystem($this->elsewhere);
        self::getContainer()->set(InMemoryBillingSystem::class, $this->billing);
        $this->logInAs();
    }

    /**
     * One line of CHF 490.00: CHF 529.70 with VAT.
     */
    private function draft(?string $email = 'rechnung@example.ch', int $unitPriceRappen = 49000): string
    {
        $id = EntityId::generate();
        $this->dispatch(new SaveInvoice(
            $id,
            self::COMPANY,
            null,
            new CustomerDetails('Schloss Beispiel AG', 'Schlossweg 1', '3000', 'Bern', $email),
            'Premium 2027',
            new \DateTimeImmutable('2027-01-04'),
            new \DateTimeImmutable('2027-02-03'),
            [new InvoiceLineInput('Premium 2027', 1, $unitPriceRappen)],
        ));

        return $id;
    }

    private function issued(int $unitPriceRappen = 49000): string
    {
        $id = $this->draft(unitPriceRappen: $unitPriceRappen);
        $this->dispatch(new PrepareCustomer($id, null, true, null));
        $this->dispatch(new BeginTransfer($id));
        $this->dispatch(new CompleteTransfer($id));

        return $id;
    }

    private static function address(string $id, string $action = ''): string
    {
        return '/admin/rechnungen/'.$id.('' === $action ? '' : '/'.$action);
    }

    private function open(string $url): Crawler
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler;
    }

    private function assertState(string $expected, string $id): void
    {
        self::assertSame($expected, $this->column('state', $id));
    }

    private function column(string $column, string $id): mixed
    {
        return $this->connection->fetchOne(\sprintf('SELECT %s FROM billing_invoices WHERE id = ?', $column), [$id]);
    }

    /**
     * The response leads to the address, and the page there shows the message.
     */
    private function assertLeadsTo(string $url, string $message): Crawler
    {
        self::assertResponseRedirects($url, 303);
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($message, $crawler->filter('.toast')->text());

        return $crawler;
    }
}
