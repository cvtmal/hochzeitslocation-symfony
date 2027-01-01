<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Billing\Adapter\Bexio\BexioBillingSystem;
use App\Billing\Adapter\InMemory\InMemoryBillingSystem;
use App\Factory\BillingCustomerFactory;
use App\Factory\BillingInvoiceFactory;
use App\Factory\CompanyFactory;
use App\Tests\Support\Admin\AdminSession;
use App\Tests\Support\Http\WixImageResponses;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * Before Bexio is set up (S35): everything up to the transfer works, and no request leaves. With the real adapter.
 */
final class InvoicesWithoutTokenTest extends WebTestCase
{
    use AdminSession {
        setUp as private openSession;
    }
    use Factories;

    private const string LIST = '/admin/rechnungen';
    private const string NOT_SET_UP = 'Die Rechnungsstellung ist noch nicht eingerichtet. Zugang und Konten trägst du unter Einstellungen → Bexio ein.';
    private const string STAYS_DRAFT = self::NOT_SET_UP.' Die Rechnung bleibt ein Entwurf.';

    private WixImageResponses $http;

    protected function setUp(): void
    {
        $this->openSession();

        $http = self::getContainer()->get(WixImageResponses::class);
        self::assertInstanceOf(WixImageResponses::class, $http);
        $this->http = $http;
        self::getContainer()->set(InMemoryBillingSystem::class, self::getContainer()->get(BexioBillingSystem::class));
        $this->logInAs();
    }

    public function test_an_invoice_is_written_changed_and_deleted(): void
    {
        $this->client->request('GET', self::LIST.'/neu?company='.CompanyFactory::createOne()->id());
        $this->client->submitForm('Speichern', [
            'invoice[customerName]' => 'Schloss Beispiel AG',
            'invoice[customerStreet]' => 'Schlossweg 1',
            'invoice[customerPostcode]' => '3000',
            'invoice[customerCity]' => 'Bern',
            'invoice[title]' => 'Premium 2027',
            'invoice[lines][0][text]' => 'Premium 2027',
            'invoice[lines][0][unitPrice]' => '490',
        ]);
        $this->assertToast('Die Rechnung ist gespeichert.');

        $this->client->clickLink('Bearbeiten');
        $this->client->submitForm('Speichern', ['invoice[title]' => 'Premium 2028']);
        $this->assertToast('Die Rechnung ist gespeichert.');
        self::assertSelectorTextSame('h1', 'Premium 2028');

        $this->client->submit($this->client->getCrawler()->filter('form[name="delete_invoice"]')->form());
        $this->assertToast('«Premium 2028» ist gelöscht.');

        self::assertSame(0, (int) $this->connection->fetchOne('SELECT count(*) FROM billing_invoices'));
        self::assertSame([], $this->http->requested());
    }

    public function test_the_transfer_of_a_first_invoice_says_what_is_missing(): void
    {
        $id = BillingInvoiceFactory::createOne()->id();
        $url = self::LIST.'/'.$id.'/uebertragen';

        foreach (['GET', 'POST'] as $method) {
            $crawler = $this->client->request($method, $url, 'POST' === $method ? ['transfer' => ['customer' => 'neu', '_token' => 'csrf-token']] : []);

            self::assertResponseIsSuccessful();
            self::assertStringContainsString(self::STAYS_DRAFT, $crawler->filter('main')->text());
            self::assertCount(0, $crawler->filter('#transfer-form button[type="submit"]'));
        }

        $this->assertState('draft', $id);
        self::assertSame([], $this->http->requested());
    }

    /**
     * The token was there once: without a search, only the transfer itself finds out.
     */
    public function test_the_transfer_to_a_linked_customer_leaves_a_draft(): void
    {
        $invoice = BillingInvoiceFactory::createOne();
        BillingCustomerFactory::createOne(['companyId' => $invoice->companyId(), 'reference' => '1']);

        $crawler = $this->client->request('GET', self::LIST.'/'.$invoice->id().'/uebertragen');
        $this->client->submit($crawler->filter('#transfer-form')->form());

        self::assertResponseRedirects(self::LIST.'/'.$invoice->id(), 303);
        $this->assertToast(self::STAYS_DRAFT);
        $this->assertState('draft', $invoice->id());
        self::assertSame([], $this->http->requested());
    }

    public function test_what_needs_bexio_for_an_issued_invoice_is_a_message(): void
    {
        $id = BillingInvoiceFactory::new()->issued('871', 'RE-00871')->create()->id();
        $record = self::LIST.'/'.$id;

        $this->client->request('GET', self::LIST);
        $this->client->submitForm('Alle Stände abrufen');
        $this->assertToast(self::NOT_SET_UP);

        $this->client->request('GET', $record.'/pdf');
        $this->assertToast(self::NOT_SET_UP);

        $this->client->submitForm('Stand abrufen');
        $this->assertToast(self::NOT_SET_UP);

        $this->client->submit($this->client->getCrawler()->filter('form[name="cancel_invoice"]')->form());
        $this->assertToast(self::NOT_SET_UP);

        $crawler = $this->client->request('GET', $record.'/senden');
        $crawler = $this->client->submit($crawler->filter('form[name="send_invoice"]')->form());
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString(self::NOT_SET_UP, $crawler->filter('main')->text());

        $this->assertState('open', $id);
        self::assertSame([], $this->http->requested());
    }

    /**
     * The response is a redirect, and the page it leads to shows this message and no other.
     */
    private function assertToast(string $message): void
    {
        $crawler = $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSame([$message], $crawler->filter('.toast')->each(static fn (Crawler $toast): string => $toast->text()));
    }

    private function assertState(string $expected, string $id): void
    {
        self::assertSame($expected, $this->connection->fetchOne('SELECT state FROM billing_invoices WHERE id = ?', [$id]));
    }
}
