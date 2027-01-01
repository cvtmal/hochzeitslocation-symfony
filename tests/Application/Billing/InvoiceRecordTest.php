<?php

declare(strict_types=1);

namespace App\Tests\Application\Billing;

use App\Billing\Command\BeginTransfer;
use App\Billing\Command\CancelInvoice;
use App\Billing\Command\RefreshInvoices;
use App\Billing\Command\SendInvoice;
use App\Billing\Exception\BillingRequestRefused;
use App\Billing\Exception\BillingUnavailable;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Billing\ShowsInvoiceScreens;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;

/**
 * The page of one invoice (S35): what it shows, its actions by state, and the PDF.
 */
final class InvoiceRecordTest extends WebTestCase
{
    use Factories;
    use ShowsInvoiceScreens;

    /**
     * @param list<string> $actions
     */
    #[DataProvider('states')]
    public function test_the_page_offers_only_what_the_state_allows(string $state, array $actions): void
    {
        $id = \in_array($state, ['draft', 'transferring'], true) ? $this->draft() : $this->issued();
        match ($state) {
            'transferring' => $this->dispatch(new BeginTransfer($id)),
            'partly_paid' => $this->pay($id, 10000),
            'paid' => $this->pay($id, 52970),
            'cancelled' => $this->dispatch(new CancelInvoice($id)),
            default => null,
        };

        $crawler = $this->open(self::address($id));

        $this->assertState($state, $id);
        self::assertSame($actions, $crawler->filter('.record-header__actions .btn')->each(static fn (Crawler $button): string => trim($button->text())));
        self::assertCount('transferring' === $state ? 1 : 0, $crawler->filter('#invoice-unknown-outcome'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function states(): iterable
    {
        yield 'draft' => ['draft', ['Löschen', 'Bearbeiten', 'Übertragen']];
        yield 'transferring' => ['transferring', ['Erneut übertragen']];
        yield 'open' => ['open', ['Stornieren', 'Stand abrufen', 'PDF', 'Senden']];
        yield 'partly paid' => ['partly_paid', ['Stand abrufen', 'PDF', 'Senden']];
        yield 'paid' => ['paid', ['Stand abrufen', 'PDF', 'Senden']];
        yield 'cancelled' => ['cancelled', ['Stand abrufen', 'PDF']];
    }

    public function test_the_page_shows_amounts_dates_and_the_mail(): void
    {
        $id = $this->issued(49002);
        $this->dispatch(new SendInvoice($id, 'chef@example.ch', 'Rechnung', 'Hallo'));
        $this->pay($id, 60000);

        $crawler = $this->open(self::address($id));

        self::assertSame('RE-00001', $crawler->filter('h1')->text());
        self::assertSame(
            ['Netto' => 'CHF 490.02', 'MWST' => 'CHF 39.69', 'Rundung' => '−CHF 0.01', 'Total' => 'CHF 529.70'],
            self::facts($crawler->filter('.billing-totals')),
        );
        $facts = self::facts($crawler->filter('[aria-labelledby="invoice-facts"] dl'));
        self::assertSame('04.01.2027', $facts['Datum']);
        self::assertSame('03.02.2027', $facts['Fällig am']);
        self::assertSame('CHF 600', $facts['Bezahlt']);
        self::assertSame('−CHF 70.30', $facts['Offen']);
        self::assertSame('20.01.2027', $facts['Letzte Zahlung']);
        self::assertStringEndsWith(' an chef@example.ch', $facts['Gesendet']);
        self::assertArrayHasKey('Stand vom', $facts);
        self::assertStringContainsString('Schlossweg 1', $crawler->filter('[aria-labelledby="invoice-customer"]')->text());
        self::assertStringContainsString('8.1 %', $crawler->filter('#invoice-lines')->text());
    }

    public function test_a_draft_without_a_rounding_shows_neither_it_nor_payments(): void
    {
        $crawler = $this->open(self::address($this->draft(unitPriceRappen: 50000)));

        self::assertSame('Premium 2027', $crawler->filter('h1')->text());
        self::assertArrayNotHasKey('Rundung', self::facts($crawler->filter('.billing-totals')));
        self::assertSame(['Datum', 'Fällig am'], array_keys(self::facts($crawler->filter('[aria-labelledby="invoice-facts"] dl'))));
    }

    public function test_a_draft_is_deleted(): void
    {
        $id = $this->draft();

        $this->press('delete', $id);

        $this->assertLeadsTo('/admin/rechnungen', '«Premium 2027» ist gelöscht.');
        self::assertFalse($this->column('state', $id));
    }

    public function test_an_invoice_that_a_colleague_issued_meanwhile_is_not_deleted(): void
    {
        $id = $this->draft();
        $crawler = $this->open(self::address($id));
        $this->dispatch(new BeginTransfer($id));

        $this->client->submit($crawler->filter('form[name="delete_invoice"]')->form());

        $this->assertLeadsTo(self::address($id), 'Das geht mit dem jetzigen Status der Rechnung nicht.');
        $this->assertState('transferring', $id);
    }

    public function test_an_open_invoice_is_cancelled(): void
    {
        $id = $this->issued();

        $this->press('cancel', $id);

        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist storniert.');
        $this->assertState('cancelled', $id);
    }

    public function test_an_invoice_with_a_payment_over_there_is_not_cancelled(): void
    {
        $id = $this->issued();
        $this->elsewhere->recordPayment('1', 10000, new \DateTimeImmutable('2027-01-20'));

        $this->press('cancel', $id);

        $this->assertLeadsTo(self::address($id), 'In Bexio ist schon eine Zahlung zu dieser Rechnung erfasst.');
        $this->assertState('open', $id);
    }

    public function test_the_state_is_fetched(): void
    {
        $id = $this->issued();
        $this->elsewhere->recordPayment('1', 52970, new \DateTimeImmutable('2027-01-20'));

        $this->press('refresh', $id);

        $this->assertLeadsTo(self::address($id), 'Die Rechnung ist auf dem neusten Stand.');
        $this->assertState('paid', $id);
    }

    public function test_a_failed_refresh_is_a_message(): void
    {
        $id = $this->issued();
        $this->billing->failNext('invoice', BillingUnavailable::because('Timeout.'));

        $this->press('refresh', $id);

        $this->assertLeadsTo(self::address($id), 'Bexio antwortet gerade nicht.');
    }

    public function test_a_post_from_another_site_changes_nothing(): void
    {
        $id = $this->draft();

        $this->client->request('POST', self::address($id, 'loeschen'), ['delete_invoice' => ['_token' => 'csrf-token']], server: ['HTTP_SEC_FETCH_SITE' => 'cross-site']);

        $this->assertLeadsTo(self::address($id), 'Das hat nicht geklappt.');
        $this->assertState('draft', $id);
    }

    public function test_the_pdf_is_a_download_named_after_the_number(): void
    {
        $id = $this->issued();
        $this->connection->executeStatement("UPDATE billing_invoices SET number = 'RE 7/ä\"2' WHERE id = ?", [$id]);

        $this->client->request('GET', self::address($id, 'pdf'));

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertResponseHeaderSame('Content-Disposition', 'attachment; filename=Rechnung-RE-7-2.pdf');
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function test_a_refused_pdf_is_a_message(): void
    {
        $id = $this->issued();
        $this->billing->failNext('pdf', BillingRequestRefused::notFound());

        $this->client->request('GET', self::address($id, 'pdf'));

        $this->assertLeadsTo(self::address($id), 'Bexio hat die Anfrage abgelehnt.');
    }

    public function test_a_draft_has_no_pdf_and_nothing_is_asked(): void
    {
        $id = $this->draft();

        $this->client->request('GET', self::address($id, 'pdf'));

        $this->assertLeadsTo(self::address($id), 'Das geht mit dem jetzigen Status der Rechnung nicht.');
        self::assertSame(0, $this->billing->totalCalls());
    }

    public function test_an_unknown_invoice_is_not_found(): void
    {
        $id = EntityId::generate();

        foreach ([['GET', ''], ['POST', 'loeschen'], ['POST', 'stornieren'], ['POST', 'abrufen'], ['GET', 'pdf'], ['GET', 'uebertragen'], ['GET', 'senden']] as [$method, $action]) {
            $this->client->request($method, self::address($id, $action));
            if ($this->client->getResponse()->isRedirect(self::address($id))) {
                $this->client->followRedirect();
            }
            self::assertResponseStatusCodeSame(404, $method.' '.$action);
        }
    }

    private function press(string $action, string $id): void
    {
        $this->client->submit($this->open(self::address($id))->filter(\sprintf('form[name="%s_invoice"]', $action))->form());
    }

    private function pay(string $id, int $rappen): void
    {
        $this->elsewhere->recordPayment('1', $rappen, new \DateTimeImmutable('2027-01-20'));
        $this->dispatch(new RefreshInvoices($id));
    }

    /**
     * @return array<string, string> value by label
     */
    private static function facts(Crawler $list): array
    {
        $text = static fn (Crawler $node): string => trim($node->text());

        return array_combine($list->filter('dt')->each($text), $list->filter('dd')->each($text));
    }
}
